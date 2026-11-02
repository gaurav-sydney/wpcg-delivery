"""Build AP 0.82.0 native import files; empty trigger prevents activation."""
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parent
CODE='''export const code = async (inputs) => {
  const c = inputs.command;
  if (!c || c.contract_version !== '1.0' || c.operation !== 'OPERATION') throw new Error('INVALID_COMMAND');
  for (const key of ['command_id','idempotency_key','event_id','participant_id','authority_ref']) {
    if (typeof c[key] !== 'string' || !c[key]) throw new Error('MISSING_' + key);
  }
  if (c.authority_ref !== 'fixture-only' || !Number.isInteger(c.expected_row_version)) throw new Error('FIXTURE_ONLY');
  if (c.event_id !== 'event-demo-001' || c.participant_id !== 'vendor-demo-001') throw new Error('SCOPE_MISMATCH');
  return {contract_version:'1.0',command_id:c.command_id,event_id:c.event_id,
    participant_id:c.participant_id,operation:c.operation,status:'SUCCEEDED',
    evidence_state:'MOCKED',external_effects:false,provider_receipt_id:null,
    data:DATA, limitation:'Local native draft fixture. No provider operation, durable claim or authentication.'};
};'''
DATA={
 'create_upload_folder':"{folder_id:'fixture-private-folder',upload_url:'https://upload.invalid/fixture',access_scope:'participant-only',private_documents:true,public_sharing:false}",
 'read_register':"{row_version:c.expected_row_version, tabs:['Participants','Events','Activity','Content'], source:'fixture', participant_id:c.participant_id,event_id:c.event_id}"
}
for op,data in DATA.items():
 command={'contract_version':'1.0','command_id':'fixture-'+op,'idempotency_key':'fixture-'+op,'event_id':'event-demo-001','participant_id':'vendor-demo-001','operation':op,'expected_row_version':1,'authority_ref':'fixture-only','payload':{}}
 action={'name':'step_1','type':'CODE','valid':True,'displayName':'Fixture '+op,
  'lastUpdatedDate':'2026-10-14T00:00:00.000Z','settings':{'input':{'command':command},
  'sourceCode':{'code':CODE.replace('OPERATION',op).replace('DATA',data),'packageJson':'{"dependencies":{}}'},
  'errorHandlingOptions':{'retryOnFailure':{'value':False},'continueOnFailure':{'value':False}}}}
 flow={'displayName':'WPCG fixture '+op,'valid':False,'schemaVersion':'20','notes':[],
  'trigger':{'name':'trigger','type':'EMPTY','valid':False,'displayName':'Unbound trigger — do not publish',
   'lastUpdatedDate':'2026-10-14T00:00:00.000Z','settings':{},'nextAction':action}}
 template={'name':flow['displayName'],'description':'Unpublished synthetic fixture only; no provider bindings.',
  'type':'CUSTOM','summary':'WPCG isolated provider seam fixture','tags':[],'blogUrl':None,'metadata':None,
  'author':'WPCG prototype','categories':[],'pieces':[],'platformId':None,'flows':[flow],'tables':[]}
 (ROOT/(op+'.json')).write_text(json.dumps(template,indent=2)+'\n')
