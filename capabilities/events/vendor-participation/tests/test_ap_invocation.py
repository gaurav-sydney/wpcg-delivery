import importlib.util
import io
import json
import os
import pathlib
import unittest
from unittest.mock import patch

P = pathlib.Path(__file__).resolve().parents[1] / 'orchestration/windmill/vendor_participation.flow/ap_request.py'
spec = importlib.util.spec_from_file_location('ap_request', P)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class InvocationTest(unittest.TestCase):
    def test_authenticated_raw_command_and_correlated_response(self):
        command = dict(command_id='synthetic', idempotency_key='unique', event_id='event', participant_id='vendor', operation='prepare_participation_review', expected_row_version=1, contract_version='1.0')
        response = dict(command, proposal_hash='hash', status='SUCCEEDED', evidence_state='MOCKED_XLS', external_effects=False, receipts=[], persisted=False)
        calls = []
        def open_request(req, **kwargs):
            calls.append(req)
            return io.BytesIO(json.dumps('unit-test-key' if len(calls) == 1 else response).encode())
        with patch.dict(os.environ, WM_TOKEN='unit-token', BASE_INTERNAL_URL='https://windmill.invalid'), patch('urllib.request.urlopen', side_effect=open_request):
            actual = m.main({'command':command, 'proposal_hash':'hash'})
        self.assertEqual(actual, response)
        self.assertEqual(len(calls), 2)
        sent = json.loads(calls[1].data)
        self.assertEqual(sent['command_id'], 'synthetic')
        self.assertFalse(sent['approval_ref']['identity_verified'])
        self.assertEqual(calls[1].get_header('X-fractedge-vendor-key'), 'unit-test-key')

if __name__ == '__main__': unittest.main()
