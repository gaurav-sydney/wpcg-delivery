import pathlib
import runpy
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[1] / 'orchestration/windmill/vendor_participation.flow'
normalize = runpy.run_path(str(ROOT / 'review_response.py'))['main']
validate = runpy.run_path(str(ROOT / 'revalidate.py'))['main']

class ReviewResponseTests(unittest.TestCase):
    def test_timeout_error_normalized_to_null(self):
        self.assertIsNone(normalize({'error': {'name': 'SuspendTimeout', 'message': 'timeout'}}))

    def test_approval_rejection_and_hash_checks_preserved(self):
        for decision in ({'decision':'approve', 'proposal_hash':'exact'}, {'decision':'reject'}, {'decision':'approve', 'proposal_hash':'wrong'}):
            self.assertEqual(normalize(decision), decision)
        policy = {'proposal_hash':'exact', 'command':{'expected_row_version':1,'participant_id':'p','event_id':'e'}}
        row = {'row_version':1,'participant_id':'p','event_id':'e'}
        self.assertTrue(validate(policy, normalize({'decision':'approve','proposal_hash':'exact'}), row)['valid'])
        self.assertFalse(validate(policy, normalize({'decision':'approve','proposal_hash':'wrong'}), row)['valid'])
        self.assertFalse(validate(policy, normalize({'decision':'reject'}), row)['valid'])
        self.assertFalse(validate(policy, normalize({'decision':'approve','proposal_hash':'exact'}), dict(row,row_version=2))['valid'])
