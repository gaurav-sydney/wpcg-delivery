import * as wmill from "windmill-client";
// FE-110: the approval page only. On Windmill CE a GET on the raw resume URL resumes the step with no login, and a job
// result is readable by anyone with jobs:read, so the raw resume and cancel URLs never go into a result.
export async function main(proposal: object) {
 const urls = await wmill.getResumeUrls();
 return {proposal, approval_page: urls.approvalPage, identity_verified:false, consequential_effects_enabled:false};
}
