import * as wmill from "windmill-client";
export async function main(proposal: object) {
 const urls = await wmill.getResumeUrls();
 return {proposal, urls, identity_verified:false, consequential_effects_enabled:false};
}
