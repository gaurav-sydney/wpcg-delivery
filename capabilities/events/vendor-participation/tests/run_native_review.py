"""One authorized synthetic run; no retries, secrets or resume URLs in evidence."""
import importlib.util
import json
import pathlib
import sys
import time
import urllib.parse
import urllib.request
import uuid

ROOT = pathlib.Path(__file__).resolve().parents[1]

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        raise RuntimeError('RESUME_REDIRECT_DENIED')


def main():
    spec = importlib.util.spec_from_file_location('vendor_tools', '/opt/data/delivery/tools/vendor_tools.py')
    tools = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(tools)
    config = json.loads(tools.CONFIG.read_text())
    evidence = {'identity_verified': False, 'child_jobs': {}, 'resumed': False}
    output = pathlib.Path(sys.argv[1])
    def save():
        output.write_text(json.dumps(evidence, indent=2))
    def call(method, path, data=None):
        status, result = tools.call(method, path, data)
        if status not in (200, 201):
            raise RuntimeError('WINDMILL_HTTP_' + str(status))
        return result
    def get(job):
        return call('GET', '/jobs_u/get/' + str(uuid.UUID(job)))
    started = time.monotonic()
    try:
        args = json.loads((ROOT / 'tests/native-request.json').read_text())
        unique = 'fra20-' + str(uuid.uuid4())
        args['request'].update(command_id=unique, idempotency_key=unique)
        evidence['command_id'] = unique
        job = call('POST', '/jobs/run/f/' + config['flow'], args)
        evidence['root_job_id'] = job
        save()
        deadline = time.monotonic() + 160
        while time.monotonic() < deadline:
            root = get(job)
            if root.get('type') == 'CompletedJob':
                result = root.get('result')
                evidence.update(runtime_success=root.get('success'), result=result)
                save()
                assert evidence['resumed'], 'NATIVE_REVIEW_NOT_RESUMED'
                assert root.get('success') is True and isinstance(result, dict), 'ROOT_FAILED'
                assert result.get('status') == 'SUCCEEDED', 'BUSINESS_NOT_SUCCEEDED'
                for field in ('command_id', 'idempotency_key', 'event_id', 'participant_id'):
                    assert result.get(field) == args['request'][field], 'CORRELATION_' + field
                assert result.get('proposal_hash') == evidence['proposal_hash'], 'PROPOSAL_MISMATCH'
                assert result.get('evidence_state') == 'MOCKED_XLS', 'AP_NOT_MOCKED'
                assert result.get('external_effects') is False and result.get('receipts') == [], 'EFFECT_BOUNDARY'
                assert evidence['storage_evidence'] == 'STUBBED_XLS', 'WM_NOT_STUBBED'
                evidence['assertions_passed'] = True
                break
            if not evidence['resumed']:
                modules = root.get('flow_status', {}).get('modules', [])
                route = next((m for m in modules if m['id'] == 'route' and m.get('job')), None)
                if route:
                    evidence['child_jobs']['route'] = route['job']
                    nested = get(route['job'])
                    children = nested.get('flow_status', {}).get('modules', [])
                    review = next((m for m in children if m['id'] == 'review' and m.get('type') == 'Success'), None)
                    waiting = any(m.get('type') == 'WaitingForEvents' for m in children)
                    if review and waiting:
                        evidence['child_jobs']['review'] = review['job']
                        value = get(review['job'])['result']
                        evidence['proposal_hash'] = value['proposal']['proposal_hash']
                        evidence['storage_evidence'] = value['proposal']['storage_evidence']
                        url = value['urls']['resume']
                        actual, expected = urllib.parse.urlsplit(url), urllib.parse.urlsplit(config['base_url'])
                        assert (actual.scheme, actual.netloc) == (expected.scheme, expected.netloc), 'RESUME_ORIGIN_MISMATCH'
                        assert not actual.username and not actual.password, 'RESUME_USERINFO_DENIED'
                        payload = {'decision': 'approve', 'proposal_hash': evidence['proposal_hash']}
                        request = urllib.request.Request(url, data=json.dumps(payload).encode(), method='POST', headers={'Content-Type': 'application/json'})
                        with urllib.request.build_opener(NoRedirect).open(request, timeout=20) as response:
                            evidence['resume_http'] = response.status
                            assert response.status in (200, 201, 204), 'RESUME_FAILED'
                        evidence['resumed'] = True
                        save()
            time.sleep(1)
        else:
            raise RuntimeError('DRIVER_DEADLINE')
    except Exception as exc:
        # Do not stringify network exceptions: they can contain capability URLs.
        evidence['failure_type'] = type(exc).__name__
        if isinstance(exc, AssertionError):
            evidence['assertion_failure'] = str(exc)
        evidence['assertions_passed'] = False
    evidence['elapsed_seconds'] = round(time.monotonic() - started, 3)
    save()
    print(json.dumps(evidence))
    return 0 if evidence.get('assertions_passed') else 1

if __name__ == '__main__':
    sys.exit(main())
