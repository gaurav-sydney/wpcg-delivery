import hashlib,json
def main(request, sheet):
    p=sheet['record']
    for name in ('event_id','participant_id'):
        if request[name] != p[name]: raise ValueError('IDENTITY_MISMATCH')
    if request['operation'] != 'prepare_participation_review': raise ValueError('UNSUPPORTED_OPERATION')
    command={k:request[k] for k in ('contract_version','command_id','idempotency_key','event_id','participant_id','operation','expected_row_version')}
    command['payload']={'record':p,'checklist':[]}
    proposal=hashlib.sha256(json.dumps(command,sort_keys=True,separators=(',',':')).encode()).hexdigest()
    old=sheet['receipts'].get(request['idempotency_key'])
    reason=''
    if old: reason='REPLAYED' if old.get('proposal_hash')==proposal else 'IDEMPOTENCY_CONFLICT'
    elif request['expected_row_version'] != p['row_version']: reason='STALE_RECORD'
    elif p.get('participation') in ('cancelled','declined') or p.get('hold'): reason='INACTIVE'
    return {'reason':reason,'proposal_hash':proposal,'command':command,'receipt':old,'storage_evidence':'STUBBED_XLS'}
