# WPCG social publishing

This delivery capability accepts a natural-language request and an optional image, prepares concise WPCG social copy and creates a RobinReach draft only after the selected interaction surface has satisfied its review contract.

The original n8n hosted chat remains available during migration. The Activepieces MVP adds the intended mobile interaction and human-in-the-loop path:

`Activepieces Chat UI -> n8n preview API -> Activepieces stored preview -> approve/revise/reject in the same chat -> n8n approved-draft API -> RobinReach draft`

Activepieces owns the chat, file intake and resumable human decision. n8n owns AI/image interpretation and every RobinReach API effect. Windmill registers and later orchestrates the material process; it does not absorb either integration.

The MVP supports the connected WPCG Facebook and Instagram profiles. It never schedules or publishes. Instagram requires an uploaded image. WordPress remains outside this social slice.

Source-controlled n8n workflows:

- `integrations/n8n/wpcg-social-publishing-agent.workflow.json`: transitional direct n8n chat, deployed as `flo76FbJ4MeMVkD1`;
- `integrations/n8n/wpcg-social-preview-api.workflow.json`: authenticated preview with no provider write, deployed as `7wC8Pepbxrmi1nkC`;
- `integrations/n8n/wpcg-social-approved-draft-api.workflow.json`: authenticated, idempotent RobinReach draft commit, deployed active as `bqKhlX4b8PHpHO99`.

The Activepieces flow is `r2Zt6UI1xRafGg9vC9jpJ` and its [published chat](https://activepieces-ytey.srv1972770.hstgr.cloud/chats/r2Zt6UI1xRafGg9vC9jpJ) is enabled. A complete brief returns a preview. The next message may be `approve`, `reject`, or free-text revision instructions. Activepieces stores the pending preview under the chat session, so approval remains a resumable boundary across separate chat runs. Only an exact approve command with a pending preview calls the draft-only commit webhook.

Activepieces `0.82.0` lacks project variables and its Todos/waitpoint routes return HTTP 404. The compatibility implementation stores the machine-local bridge value in the encrypted connection `WPCG n8n bridge token (compat)`. A Code step receives the complete encrypted connection reference, reads `props.apiKey` only in memory, and returns no credential data. Do not paste the value into flow source, Git, a run log or chat. Replace this compatibility path with native project variables and a supported resumable approval primitive after a separately tested Activepieces upgrade.

The hosted Activepieces chat accepts files and is mobile-friendly. Its published URL is public to anyone with the link, so the MVP should be launched from a controlled Studio surface. The current effect gate is possession of a pending preview in the same chat session plus an explicit `approve` command. A later authenticated proxy or authenticated chat channel can replace the public-link trigger without changing the n8n contracts.

The text, mobile image preview, clarification, revision, rejection, approval and idempotent replay paths are proven. RobinReach read-back confirmed test draft `1076732` is still a Facebook draft and has never been scheduled or published. Approved media-draft creation and provider read-back remain the next regression scenario.

The current RobinReach brand has no saved templates, content pillars, hashtag groups, brand tone or learned writing style. The workflow therefore contains a lean baseline prompt. Replace that baseline with approved WPCG brand context when it is promoted into the repository or RobinReach library.

