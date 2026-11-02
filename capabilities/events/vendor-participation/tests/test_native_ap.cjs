const fs=require('node:fs'), path=require('node:path'), assert=require('node:assert/strict'), vm=require('node:vm');
(async()=>{
 for(const op of ['create_upload_folder','read_register']){
  const p=JSON.parse(fs.readFileSync(path.join(__dirname,'../integrations/activepieces/native',op+'.json')));
  // AP 0.82.0 template-parser accepts this native flows envelope.
  assert(p.name && Array.isArray(p.flows) && p.flows[0].trigger);
  const f=p.flows[0],t=f.trigger,a=t.nextAction;
  assert.equal(f.schemaVersion,'20');assert.equal(f.valid,false);assert.equal(t.type,'EMPTY');assert.equal(t.valid,false);
  assert.equal(a.type,'CODE');assert.equal(typeof a.lastUpdatedDate,'string');
  assert.equal(a.settings.errorHandlingOptions.retryOnFailure.value,false);
  assert.deepEqual(JSON.parse(a.settings.sourceCode.packageJson),{dependencies:{}});
  const code=vm.runInNewContext(a.settings.sourceCode.code.replace('export const code =','const code =')+';code');
  let r=await code(a.settings.input);assert.equal(r.evidence_state,'MOCKED');assert.equal(r.external_effects,false);
  const bad=structuredClone(a.settings.input);bad.command.participant_id='other';
  await assert.rejects(code(bad),/SCOPE_MISMATCH/);
  bad.command.participant_id='vendor-demo-001';bad.command.authority_ref='live';
  await assert.rejects(code(bad),/FIXTURE_ONLY/);
 }
 console.log('2 native AP draft shapes + 6 executable fixture/negative checks passed; server import untested');
})().catch(e=>{console.error(e);process.exit(1)});
