import json
import os
import urllib.request


def main(policy):
    c = dict(policy['command'])
    c['proposal_hash'] = policy['proposal_hash']
    c['approval_ref'] = {'decision': 'approve', 'proposal_hash': policy['proposal_hash'], 'review_job_id': os.environ.get('WM_ROOT_FLOW_JOB_ID'), 'identity_verified': False}
    if c['operation'] != 'prepare_participation_review':
        raise ValueError('UNSUPPORTED_OPERATION')
    base = os.environ.get('BASE_INTERNAL_URL') or os.environ['BASE_URL']
    secret_request = urllib.request.Request(
        base.rstrip('/') + '/api/w/hermes-workspace/variables/get_value/u/gsagent2026/vendor_review_ap_key',
        headers={'Authorization': 'Bearer ' + os.environ['WM_TOKEN']})
    with urllib.request.urlopen(secret_request, timeout=15) as response:
        key = json.load(response)
    if not isinstance(key, str) or not key:
        raise ValueError('AP_BINDING_INVALID')
    request = urllib.request.Request(
        'https://activepieces-ytey.srv1972770.hstgr.cloud/api/v1/webhooks/3Eikdd43VRECcgMkT3eF5/sync',
        data=json.dumps(c).encode(), method='POST',
        headers={'Content-Type': 'application/json', 'x-fractedge-vendor-key': key})
    # No automatic retry: reconcile any uncertain outcome before another attempt.
    with urllib.request.urlopen(request, timeout=45) as response:
        result = json.load(response)
    if not isinstance(result, dict) or result.get('status') != 'SUCCEEDED':
        raise ValueError('AP_RESULT_NOT_SUCCEEDED')
    for field in ('command_id', 'idempotency_key', 'event_id', 'participant_id', 'proposal_hash', 'operation', 'expected_row_version', 'contract_version'):
        if result.get(field) != c.get(field):
            raise ValueError('AP_CORRELATION_MISMATCH:' + field)
    if result.get('evidence_state') != 'MOCKED_XLS' or result.get('external_effects') is not False or result.get('receipts') != []:
        raise ValueError('AP_MOCK_BOUNDARY_VIOLATION')
    if result.get('persisted', False) is not False:
        raise ValueError('AP_PERSISTENCE_VIOLATION')
    return result
