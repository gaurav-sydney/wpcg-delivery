def main(policy, decision, current_record):
    if not decision: return {'valid':False,'reason':'TIMEOUT_OR_CANCEL'}
    if decision.get('decision') != 'approve': return {'valid':False,'reason':'REJECTED'}
    valid=decision.get('proposal_hash')==policy['proposal_hash'] and current_record['row_version']==policy['command']['expected_row_version'] and current_record['participant_id']==policy['command']['participant_id'] and current_record['event_id']==policy['command']['event_id']
    return {'valid':valid,'reason':'' if valid else 'STALE_APPROVAL','identity_verified':False}
