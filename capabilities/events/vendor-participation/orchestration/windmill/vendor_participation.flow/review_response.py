def main(decision):
    # Native timeout/cancellation may arrive as an error object, not null.
    # Never allow an error-bearing payload to become an approval.
    if not isinstance(decision, dict) or 'error' in decision:
        return None
    return decision
