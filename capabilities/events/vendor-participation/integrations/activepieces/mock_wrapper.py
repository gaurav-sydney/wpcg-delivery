"""Executable design only. No network, secrets, LLM or persistent provider writes."""
import copy
import hashlib
import json

OPS = {'prepare_offer', 'create_upload_folder', 'check_payment', 'request_missing_items',
       'confirm_participation', 'send_instructions', 'generate_poster', 'schedule_social'}
EXTERNAL = {'prepare_offer', 'request_missing_items', 'confirm_participation', 'send_instructions', 'schedule_social'}

def digest(obj):
    return hashlib.sha256(json.dumps(obj, sort_keys=True, separators=(',', ':')).encode()).hexdigest()

def context(request):
    r = copy.deepcopy(request)
    if r.get('mode', 'mock') != 'mock':
        raise ValueError('LIVE_DISABLED: this package is an executable mock design')
    for key in ('command_id', 'session_id', 'event_id', 'participant_id', 'operation', 'record', 'event'):
        if not r.get(key):
            raise ValueError('Missing ' + key)
    if r['operation'] not in OPS:
        raise ValueError('Unsupported operation')
    p = r['record']
    if p.get('event_id') != r['event_id'] or p.get('participant_id') != r['participant_id']:
        raise ValueError('Identity mismatch')
    if r['event'].get('event_id') != r['event_id']:
        raise ValueError('Event mismatch')
    r.setdefault('state', {'receipts': {}, 'activity': [], 'content': []})
    r.setdefault('payload', {})
    r.setdefault('provider_fixture', {})
    return r

def plan(c):
    """Mock replacement seam for one real reasoning agent; never claim LLM execution."""
    p, e = c['record'], c['event']
    missing = []
    if p.get('logo_review') != 'accepted': missing.append('approved logo')
    if p.get('insurance') not in ('accepted', 'not_required'): missing.append('reviewed insurance')
    if p.get('payment') not in ('paid', 'waived'): missing.append('payment')
    payload = copy.deepcopy(c['payload'])
    if c['operation'] == 'prepare_offer': payload.update(fee=p.get('agreed_fee'), payment_waived=p.get('payment')=='waived')
    if c['operation'] == 'request_missing_items': payload['missing_items'] = missing
    if c['operation'] == 'send_instructions': payload['instructions'] = e.get('instructions')
    if c['operation'] == 'generate_poster':
        payload = {'template_version': e.get('template_version'), 'event': e.get('public'),
                   'participants': [{'participant_id': p['participant_id'], 'business_name': p.get('business_name'),
                   'description': p.get('description'), 'logo_file_id': p.get('logo_file_id'),
                   'logo_version': p.get('logo_version')}], 'publicity_permission': p.get('publicity_permission')}
    command = {'contract_version':'1.0', 'command_id':c['command_id'],
               'idempotency_key':digest({'command_id':c['command_id'],'event_id':c['event_id'],'participant_id':c['participant_id']}),
               'authority_ref':'mock-policy-checkpoint-only', 'operation': c['operation'], 'participant_id': c['participant_id'],
               'event_id': c['event_id'], 'expected_row_version': c.get('expected_row_version'), 'payload': payload}
    return {'context': c, 'planner_evidence': 'MOCKED', 'rationale': 'Fixture-selected operation with current record context',
            'missing_items': missing, 'command': command, 'proposal_hash': digest(command)}

def guard(x):
    c, cmd = x['context'], x['command']
    p, e, op = c['record'], c['event'], cmd['operation']
    reasons = []
    if c.get('expected_row_version') != p.get('row_version'): reasons.append('STALE_RECORD')
    if p.get('participation') in ('cancelled', 'declined') or p.get('hold'): reasons.append('PARTICIPANT_INACTIVE_OR_HELD')
    payment_ok = p.get('payment') == 'paid' or (p.get('payment') == 'waived' and p.get('fee_authority') and p.get('waiver_obligation_met', True))
    ready = p.get('participation') == 'accepted' and payment_ok and p.get('insurance') in ('accepted', 'not_required') and p.get('allocation') == 'allocated'
    if op == 'prepare_offer' and not (p.get('fee_authority') and p.get('allocation') in ('reserved','allocated')):
        reasons.append('FEE_OR_CAPACITY_NOT_APPROVED')
    if op == 'confirm_participation' and not ready: reasons.append('CONFIRMATION_REQUIREMENTS_NOT_MET')
    if op == 'request_missing_items' and not x['missing_items']: reasons.append('NOTHING_TO_CHASE')
    if op == 'send_instructions':
        required = ('version', 'arrival_window', 'departure_window', 'access_point', 'contact', 'map_ref')
        if not ready or not all(e.get('instructions', {}).get(k) for k in required): reasons.append('LOGISTICS_OR_ELIGIBILITY_MISSING')
    if op in ('generate_poster', 'schedule_social'):
        if not ready or not p.get('publicity_permission') or p.get('logo_review') != 'accepted': reasons.append('PUBLICITY_NOT_ELIGIBLE')
    if op == 'generate_poster' and not (e.get('template_version') and e.get('public')): reasons.append('PUBLIC_TEMPLATE_MISSING')
    if op == 'schedule_social':
        asset = c['payload'].get('asset', {})
        public_snapshot = plan({**c, 'operation':'generate_poster'})['command']['payload']
        if asset.get('source_hash') != digest(public_snapshot): reasons.append('STALE_ASSET')
        if not all(c['payload'].get(k) for k in ('caption', 'channels', 'schedule_at')): reasons.append('SOCIAL_PACKET_INCOMPLETE')
    status = 'BLOCKED' if reasons else 'READY'
    # Approval is deliberately exact and scoped. Authentication is a live attachment gate.
    if not reasons and op in EXTERNAL:
        a = c.get('approval', {})
        if a.get('decision') == 'reject': status = 'REJECTED'
        elif not (a.get('decision') == 'approve' and a.get('proposal_hash') == x['proposal_hash'] and a.get('actor')):
            status = 'AWAITING_APPROVAL'
    return {**x, 'gate': {'status':status, 'reasons':reasons, 'eligible':ready},
            'resume': {'command_id':c['command_id'], 'proposal_hash':x['proposal_hash'],
                       'expected_row_version':p['row_version'], 'required_decision':'approve_or_reject'} if status == 'AWAITING_APPROVAL' else None}

def ap_mock(command, fixture=None):
    """AP provider wrapper response envelope. Synthetic URIs are intentionally invalid."""
    f, op = fixture or {}, command['operation']
    token = digest(command)[:16]
    status = f.get('status', 'SUCCEEDED')
    if status not in ('SUCCEEDED', 'FAILED', 'UNKNOWN'): raise ValueError('Invalid mock status')
    data = {}
    if status == 'SUCCEEDED':
        if op == 'create_upload_folder': data = {'folder_id':'mock-folder-'+token, 'upload_url':'https://upload.invalid/'+token, 'access_scope':'participant-only'}
        elif op == 'prepare_offer': data = {'invoice_id':None if command['payload'].get('payment_waived') else 'mock-invoice-'+token,'payment_url':None if command['payload'].get('payment_waived') else 'https://payment.invalid/'+token,'message_id':'mock-message-'+token}
        elif op == 'check_payment': data = {'payment_state':f.get('payment_state','unmatched'), 'verified':f.get('verified',False), 'reference':f.get('reference')}
        elif op == 'generate_poster': data = {'asset_id':'mock-asset-'+token,'asset_url':'https://assets.invalid/'+token,'source_hash':digest(command['payload']), 'rendered':False}
        elif op == 'schedule_social': data = {'schedule_id':'mock-schedule-'+token,'published':False}
        else: data = {'message_id':'mock-message-'+token, 'delivery_state':'simulated'}
    return {'contract_version':'1.0','command_id':command['command_id'],'event_id':command['event_id'],
            'participant_id':command['participant_id'],'operation':op,'status':status,'evidence_state':'MOCKED',
            'provider_receipt_id':'mock-receipt-'+token if status == 'SUCCEEDED' else None,
            'data':data, 'error':None if status == 'SUCCEEDED' else {'code':'MOCK_'+status,'retryable':status=='FAILED'},
            'external_effects':False}

def execute(x):
    c, cmd = x['context'], x['command']
    state = copy.deepcopy(c['state'])
    key = digest({'command_id':c['command_id'], 'event_id':c['event_id'], 'participant_id':c['participant_id']})
    old = state['receipts'].get(key)
    # Replay lookup precedes stale-version rejection, but payload mismatch never reuses a receipt.
    if old:
        if old['proposal_hash'] != x['proposal_hash']:
            return {**x,'execution_status':'BLOCKED','receipt':None,'state':state,'execution_reason':'IDEMPOTENCY_CONFLICT'}
        return {**x,'execution_status':'REPLAYED','receipt':old['receipt'],'state':state}
    if x['gate']['status'] != 'READY':
        return {**x,'execution_status':x['gate']['status'],'receipt':None,'state':state}
    receipt = ap_mock(cmd, c['provider_fixture'])
    state['receipts'][key] = {'proposal_hash':x['proposal_hash'], 'receipt':receipt}
    state['activity'].append({'command_id':c['command_id'],'operation':cmd['operation'],'status':receipt['status'],'evidence_state':'MOCKED'})
    return {**x,'execution_status':receipt['status'],'receipt':receipt,'state':state}

def finish(x):
    p = copy.deepcopy(x['context']['record'])
    r, op = x['receipt'], x['command']['operation']
    state = x['state']
    if x['execution_status'] == 'SUCCEEDED':
        d = r['data']
        if op == 'create_upload_folder': p.update(folder_id=d['folder_id'],upload_link=d['upload_url'])
        elif op == 'prepare_offer': p.update(invoice_id=d['invoice_id'], payment_link=d['payment_url'],offer_delivery='simulated')
        elif op == 'check_payment':
            if d['verified'] and d['reference'] and d['payment_state'] in ('paid','partial','refunded'):
                p.update(payment=d['payment_state'], payment_reference=d['reference'])
            else: p['payment_exception'] = 'UNMATCHED_OR_UNVERIFIED'
        elif op == 'confirm_participation': p['confirmation_delivery'] = 'simulated'
        elif op == 'send_instructions': p.update(instruction_version_sent=x['command']['payload']['instructions']['version'],instruction_delivery='simulated')
        elif op == 'generate_poster': state['content'].append({**d, 'status':'MOCK_DRAFT'})
        elif op == 'schedule_social': p['social_schedule_id'] = d['schedule_id']
        p['row_version'] += 1
    ready = x['gate']['eligible']
    next_action = 'resolve_exception' if x['execution_status'] in ('FAILED','UNKNOWN','BLOCKED') or (r and r['status'] in ('FAILED','UNKNOWN')) else 'review_decision' if x['execution_status']=='AWAITING_APPROVAL' else 'review_publicity' if ready else 'complete_requirements'
    return {'contract_version':'1.0','agent_id':'wpcg.vendor-event-participation','session_id':x['context']['session_id'],
            'command_id':x['context']['command_id'],'event_id':p['event_id'],'participant_id':p['participant_id'],
            'status':x['execution_status'],'evidence_state':'MOCKED','planner_evidence':'MOCKED',
            'gate':x['gate'],'decision_request':x['resume'],'receipt':r,'record':p,'state':state,
            'next_action':next_action,'external_effects':False,
            'limitation':'State is caller-carried simulation; no live agent, AP flow, poster rendering or provider write.'}

def run(request):
    return finish(execute(guard(plan(context(request)))))

def main(command: dict, fixture: dict = None):
    return ap_mock(command, fixture)
