# Offer-a-Class capability boundary

Process assertion lives in Windmill.

The integration capability to replace the mock is:

`provision-approved-class`

Expected future implementation:
- executor: existing n8n Offer-a-Class workflow/capability;
- booking provider: TidyCal;
- input: approved normalized class request;
- output: normalized provisioning result containing request_id, booking_ref, booking_url, status and idempotency correlation;
- authoritative provider probe: read the created TidyCal booking and verify relevant class fields.

Business assertions:
1. rejected proposal must not create a booking;
2. approved proposal must produce a booking reference and URL;
3. ACTIVE requires successful provisioning verification;
4. request_id is the idempotency/correlation boundary;
5. retry must not create a duplicate booking.

Tomorrow's integration experiment should replace only `provision_approved_class`; the surrounding process and fixtures should remain stable.
