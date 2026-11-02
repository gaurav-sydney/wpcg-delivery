def main(message, step):
    return {'status':'FAILED','error':{'message':message,'step':step,'retryable':False},'external_effects':False}
