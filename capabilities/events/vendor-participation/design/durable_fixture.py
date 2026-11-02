"""Local durable Sheet/outbox substitute. FIXTURE ONLY; no provider or auth claims."""
import copy
import fcntl
import json
import os
from pathlib import Path
from contextlib import contextmanager
import kernel as k

NAMESPACE = 'wpcg-vendor-synthetic-20261014'

class Register:
    def __init__(self, root):
        self.root = Path(root) / NAMESPACE
        self.root.mkdir(parents=True, exist_ok=True, mode=0o700)
        self.path = self.root / 'register.json'

    @contextmanager
    def locked(self):
        with (self.root / 'writer.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            yield

    def read(self):
        return json.loads(self.path.read_text())

    def save(self, data):
        temp = self.root / 'register.tmp'
        with temp.open('w') as stream:
            json.dump(data, stream, sort_keys=True, indent=2)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temp, self.path)
        fd = os.open(self.root, os.O_RDONLY)
        try: os.fsync(fd)
        finally: os.close(fd)

    def seed(self, request):
        k.context(request)
        with self.locked():
            if self.path.exists(): raise ValueError('ALREADY_SEEDED')
            p = copy.deepcopy(request['record'])
            p['next_action'] = 'complete_requirements'
            self.save({'evidence_state':'MOCKED', 'namespace':NAMESPACE,
                       'Participants':{self.key(request):p}, 'Events':{request['event_id']:request['event']},
                       'Activity':[], 'Content':[], 'outbox':{}})

    @staticmethod
    def key(r): return k.digest([r['event_id'], r['participant_id']])

    def run(self, request, crash_after_outbox=False):
        # Hold one writer for the whole fixture operation. No network calls here.
        with self.locked():
            db = self.read()
            r = copy.deepcopy(request)
            rowkey = self.key(r)
            row = db['Participants'][rowkey]
            # Validate supplied identity before replacing caller-carried source facts.
            k.context(r)
            r.update(record=copy.deepcopy(row), event=db['Events'][r['event_id']],
                     state={'receipts':{}, 'activity':[], 'content':[]})
            fingerprint = k.digest({key:r.get(key) for key in
                ('command_id','session_id','event_id','participant_id','operation','expected_row_version','payload')})
            old = db['outbox'].get(r['command_id'])
            if old:
                if old['fingerprint'] != fingerprint: raise ValueError('IDEMPOTENCY_CONFLICT')
                return {'status':'REPLAYED' if old.get('result') else 'UNKNOWN',
                        'result':old.get('result'), 'record':row, 'external_effects':False,
                        'evidence_state':'MOCKED', 'next_action':row['next_action'] if old.get('result') else 'resolve_exception'}
            unresolved = [item for item in db['outbox'].values()
                          if item['command']['event_id'] == r['event_id']
                          and item['command']['participant_id'] == r['participant_id']
                          and item['status'] in ('PENDING', 'UNKNOWN')]
            if unresolved:
                return {'status':'BLOCKED', 'reason':'UNRESOLVED_EFFECT',
                        'next_action':'resolve_exception', 'record':row,
                        'evidence_state':'MOCKED', 'external_effects':False}
            x = k.guard(k.plan(k.context(r)))
            if r['operation'] == 'prepare_offer' and row.get('invoice_id'):
                x['gate'].update(status='BLOCKED', reasons=['INVOICE_ALREADY_EXISTS'])
            if x['gate']['status'] != 'READY':
                return k.finish(k.execute(x))
            db['outbox'][r['command_id']] = {'fingerprint':fingerprint,
                'proposal_hash':x['proposal_hash'], 'command':x['command'], 'status':'PENDING'}
            self.save(db)  # must precede even a synthetic effect
            if crash_after_outbox: raise RuntimeError('FIXTURE_CRASH_AFTER_OUTBOX')
            result = k.finish(k.execute(x))
            if r['operation'] == 'create_upload_folder' and result['status'] == 'SUCCEEDED':
                result['record']['upload_boundary'] = {'namespace':NAMESPACE,
                    'event_id':r['event_id'], 'participant_id':r['participant_id'],
                    'private_documents':True, 'public_sharing':False}
            result['record']['next_action'] = result['next_action']
            db['Participants'][rowkey] = result['record']
            db['Content'].extend(result['state']['content'])
            db['Activity'].append({'command_id':r['command_id'], 'proposal_hash':x['proposal_hash'],
                'receipt':result['receipt'], 'row_version':result['record']['row_version']})
            db['outbox'][r['command_id']].update(status=result['status'], result=result)
            self.save(db)
            return result

    def receive_upload(self, event_id, participant_id, expected_version, folder_id, kind, file_id):
        """Synthetic typed upload receipt; no file bytes, links, or public-folder writes."""
        if kind not in ('insurance', 'logo') or not file_id.startswith('fixture-'):
            raise ValueError('FIXTURE_UPLOAD_REQUIRED')
        with self.locked():
            db = self.read()
            p = db['Participants'][self.key({'event_id':event_id,'participant_id':participant_id})]
            if p['row_version'] != expected_version: raise ValueError('STALE_RECORD')
            if p.get('folder_id') != folder_id or not p.get('upload_boundary',{}).get('private_documents'):
                raise ValueError('UPLOAD_SCOPE_MISMATCH')
            if p.get('participation') in ('cancelled','declined') or p.get('hold'):
                raise ValueError('PARTICIPANT_INACTIVE_OR_HELD')
            p[kind + '_file_id'] = file_id
            p['insurance' if kind == 'insurance' else 'logo_review'] = 'received'
            p['row_version'] += 1
            p['next_action'] = 'review_documents'
            db['Activity'].append({'operation':'receive_upload','participant_id':participant_id,
                'file_id':file_id, 'kind':kind, 'evidence_state':'MOCKED','row_version':p['row_version']})
            self.save(db)
            return copy.deepcopy(p)
