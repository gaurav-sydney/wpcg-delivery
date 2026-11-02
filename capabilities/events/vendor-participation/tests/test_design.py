import copy, importlib.util, json, unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('kernel',ROOT/'design/kernel.py'); k=importlib.util.module_from_spec(spec);spec.loader.exec_module(k)
class DesignTests(unittest.TestCase):
 def request(self,op='confirm_participation'):
  r=json.loads((ROOT/'tests/request.json').read_text())['request'];r['operation']=op;return r
 def approve(self,r):
  first=k.run(r);self.assertEqual(first['status'],'AWAITING_APPROVAL')
  r['approval']={'decision':'approve','actor':'fixture-operator','proposal_hash':first['decision_request']['proposal_hash']};return r
 def test_confirmation_and_approval(self):
  r=self.approve(self.request());x=k.run(r);self.assertEqual(x['status'],'SUCCEEDED');self.assertFalse(x['external_effects']);self.assertEqual(x['receipt']['evidence_state'],'MOCKED')
 def test_missing_insurance(self):
  r=self.request();r['record']['insurance']='received';self.assertEqual(k.run(r)['status'],'BLOCKED')
 def test_waiver_needs_authority(self):
  r=self.request();r['record'].update(payment='waived',fee_authority=None);self.assertEqual(k.run(r)['status'],'BLOCKED')
 def test_waived_offer_has_no_invoice(self):
  r=self.request('prepare_offer');r['record']['payment']='waived';x=k.run(self.approve(r));self.assertIsNone(x['receipt']['data']['invoice_id'])
 def test_cancelled_followup(self):
  r=self.request('request_missing_items');r['record'].update(participation='cancelled',insurance='requested');self.assertEqual(k.run(r)['status'],'BLOCKED')
 def test_stale_record(self):
  r=self.request('create_upload_folder');r['expected_row_version']=0;self.assertIn('STALE_RECORD',k.run(r)['gate']['reasons'])
 def test_unverified_payment(self):
  r=self.request('check_payment');r['record']['payment']='awaiting';r['provider_fixture']={'payment_state':'paid','verified':False};x=k.run(r);self.assertEqual(x['record']['payment'],'awaiting');self.assertEqual(x['record']['payment_exception'],'UNMATCHED_OR_UNVERIFIED')
 def test_verified_payment(self):
  r=self.request('check_payment');r['record']['payment']='awaiting';r['provider_fixture']={'payment_state':'paid','verified':True,'reference':'mock-payment-001'};self.assertEqual(k.run(r)['record']['payment'],'paid')
 def test_paid_unallocated(self):
  r=self.request();r['record']['allocation']='released';self.assertEqual(k.run(r)['status'],'BLOCKED')
 def test_duplicate_and_conflicting_command(self):
  r=self.request('create_upload_folder');a=k.run(r);r['state']=a['state'];b=k.run(r);self.assertEqual(b['status'],'REPLAYED');self.assertEqual(len(b['state']['activity']),1)
  r['payload']={'changed':True};self.assertEqual(k.run(r)['status'],'BLOCKED')
 def test_unknown_does_not_retry(self):
  r=self.request('create_upload_folder');r['provider_fixture']={'status':'UNKNOWN'};a=k.run(r);r['state']=a['state'];r['provider_fixture']={};b=k.run(r);self.assertEqual(b['receipt']['status'],'UNKNOWN');self.assertEqual(b['next_action'],'resolve_exception');self.assertEqual(len(b['state']['activity']),1)
 def test_instruction_version(self):
  r=self.approve(self.request('send_instructions'));x=k.run(r);self.assertEqual(x['record']['instruction_version_sent'],'1')
  r['event']['instructions']['version']='2';self.assertEqual(k.run(r)['status'],'AWAITING_APPROVAL')
 def test_poster_and_stale_social(self):
  r=self.request('generate_poster');a=k.run(r);asset=a['receipt']['data'];self.assertFalse(asset['rendered']);self.assertNotIn('insurance',k.plan(k.context(r))['command']['payload'])
  s=self.request('schedule_social');s['payload']={'asset':asset,'caption':'Demo','channels':['demo-channel'],'schedule_at':'2026-10-16T10:00:00+11:00'};self.assertEqual(k.run(self.approve(s))['status'],'SUCCEEDED')
  s['record']['logo_version']='2';self.assertIn('STALE_ASSET',k.run(s)['gate']['reasons'])
 def test_reject_and_wrong_approval(self):
  r=self.request();r['approval']={'decision':'approve','actor':'fixture','proposal_hash':'wrong'};self.assertEqual(k.run(r)['status'],'AWAITING_APPROVAL');r['approval']['decision']='reject';self.assertEqual(k.run(r)['status'],'REJECTED')
 def test_cross_vendor_and_live_disabled(self):
  r=self.request();r['participant_id']='other';self.assertRaises(ValueError,k.run,r)
  r=self.request();r['mode']='live';self.assertRaises(ValueError,k.run,r)
 def test_native_graph_owns_control(self):
  import yaml
  f=ROOT/'orchestration/windmill/vendor_participation.flow'
  d=yaml.safe_load((f/'flow.yaml').read_text())
  route=d['value']['modules'][2]['value'];self.assertEqual(route['type'],'branchone')
  review=route['default'][0];self.assertEqual(review['suspend']['required_events'],1)
  self.assertEqual(review['suspend']['timeout'],120)
  self.assertEqual(d['value']['failure_module']['id'],'failure')
  self.assertNotIn('def run(request)',(f/'flow.yaml').read_text())
  self.assertEqual(d['value']['modules'][0]['retry']['constant']['attempts'],1)
if __name__=='__main__':unittest.main()
