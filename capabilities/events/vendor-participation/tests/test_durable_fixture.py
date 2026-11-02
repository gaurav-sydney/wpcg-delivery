import copy
import json
import sys
import tempfile
import unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'design'))
from durable_fixture import Register

class DurableTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.store = Register(self.tmp.name)
        self.r = json.loads((ROOT/'tests/request.json').read_text())['request']
        self.store.seed(self.r)

    def request(self, op, command, version=1):
        r = copy.deepcopy(self.r)
        r.update(operation=op, command_id=command, expected_row_version=version)
        return r

    def approve(self, r):
        a = self.store.run(r)
        self.assertEqual(a['status'], 'AWAITING_APPROVAL')
        r['approval'] = {'actor':'fixture-operator','decision':'approve',
                         'proposal_hash':a['decision_request']['proposal_hash']}
        return r

    def test_durable_folder_upload_and_stale_approval(self):
        approval = self.approve(self.request('confirm_participation','confirm'))
        r = self.request('create_upload_folder','folder')
        a = self.store.run(r)
        self.store = Register(self.tmp.name)
        self.assertEqual(self.store.run(r)['status'], 'REPLAYED')
        self.assertEqual(self.store.run(approval)['status'], 'BLOCKED')
        with self.assertRaisesRegex(ValueError, 'UPLOAD_SCOPE'):
            self.store.receive_upload(self.r['event_id'],self.r['participant_id'],2,'wrong','insurance','fixture-doc')
        p = self.store.receive_upload(self.r['event_id'],self.r['participant_id'],2,a['record']['folder_id'],'insurance','fixture-doc')
        self.assertEqual(p['insurance'],'received')
        self.assertEqual(p['next_action'],'review_documents')
        self.assertEqual(self.store.run(self.request('confirm_participation','confirm-new',3))['status'],'BLOCKED')

    def test_duplicate_invoice_with_new_command_and_conflicting_replay(self):
        r = self.approve(self.request('prepare_offer','offer'))
        self.assertEqual(self.store.run(r)['status'],'SUCCEEDED')
        self.assertEqual(self.store.run(r)['status'],'REPLAYED')
        self.assertEqual(self.store.run(self.request('prepare_offer','offer2',2))['status'],'BLOCKED')
        r['payload'] = {'changed':True}
        with self.assertRaisesRegex(ValueError,'IDEMPOTENCY_CONFLICT'): self.store.run(r)

    def test_crash_and_unknown_never_resend(self):
        r = self.request('create_upload_folder','crash')
        with self.assertRaisesRegex(RuntimeError,'FIXTURE_CRASH'): self.store.run(r,True)
        self.store = Register(self.tmp.name)
        self.assertEqual(self.store.run(r)['status'],'UNKNOWN')
        self.assertEqual(self.store.read()['Activity'],[])
        self.assertEqual(self.store.run(self.request('create_upload_folder','new-id'))['reason'], 'UNRESOLVED_EFFECT')

    def test_paid_unallocated_cancelled_publicity_and_identity(self):
        for change, op in [({'allocation':'released'},'confirm_participation'),
                           ({'participation':'cancelled'},'request_missing_items'),
                           ({'publicity_permission':False},'generate_poster')]:
            with self.store.locked():
                db=self.store.read(); p=db['Participants'][self.store.key(self.r)]
                p.update(self.r['record']);p.update(change);self.store.save(db)
            self.assertEqual(self.store.run(self.request(op,op))['status'],'BLOCKED')
        r=self.request('create_upload_folder','mismatch');r['record']['participant_id']='other'
        with self.assertRaisesRegex(ValueError,'Identity mismatch'): self.store.run(r)

if __name__ == '__main__': unittest.main()
