def main(request):
    return {'record': request['record'], 'receipts': request.get('receipts', {}), 'storage_evidence': 'STUBBED_XLS'}
