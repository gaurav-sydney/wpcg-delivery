#!/usr/bin/env python3
import json
from pathlib import Path


CAPABILITY = Path(__file__).parents[1]
WORKFLOW = CAPABILITY / "integrations/n8n/wpcg-social-publishing-agent.workflow.json"
PREVIEW_WORKFLOW = CAPABILITY / "integrations/n8n/wpcg-social-preview-api.workflow.json"
COMMIT_WORKFLOW = CAPABILITY / "integrations/n8n/wpcg-social-approved-draft-api.workflow.json"
AP_PROCESS = CAPABILITY / "integrations/activepieces/process.yaml"
EXPECTED_PROFILES = {14075, 14081}


def credential_bindings(workflow: dict) -> list[dict]:
    return [
        value
        for node in workflow["nodes"]
        for value in (node.get("credentials") or {}).values()
    ]


def main() -> None:
    workflow = json.loads(WORKFLOW.read_text())
    nodes = {node["name"]: node for node in workflow["nodes"]}

    trigger = nodes["When chat message received"]
    assert trigger["parameters"]["authentication"] == "n8nUserAuth"
    assert trigger["parameters"]["options"]["allowFileUploads"] is True
    assert trigger["parameters"]["options"]["responseMode"] == "lastNode"
    assert trigger["parameters"]["options"]["allowedFilesMimeTypes"] == "image/jpeg,image/png,image/webp"

    agent = nodes["WPCG Social Draft Agent"]
    assert agent["parameters"]["options"]["passthroughBinaryImages"] is True
    assert agent["parameters"]["options"]["enableStreaming"] is False

    upload = nodes["Upload Photo to RobinReach"]
    assert upload["parameters"]["url"] == "https://robinreach.com/api/v1/attachments"
    assert upload["parameters"]["authentication"] == "predefinedCredentialType"

    create = nodes["Create RobinReach Draft"]
    assert create["parameters"]["operation"] == "createPost"
    assert create["parameters"]["postAction"] == "draft"
    assert create["parameters"]["brandId"] == "2b921776bbddf97b"

    guard_source = nodes["Normalize and Guard Draft"]["parameters"]["jsCode"]
    assert all(str(profile_id) in guard_source for profile_id in EXPECTED_PROFILES)
    assert "instagram" in guard_source and "hasMedia" in guard_source

    bindings = credential_bindings(workflow)
    assert bindings
    assert all(set(binding) <= {"id", "name"} for binding in bindings)

    assert "Create RobinReach Draft" in workflow["connections"]
    assert workflow["connections"]["Create RobinReach Draft"]["main"][0][0]["node"] == "Return Draft Receipt"

    preview = json.loads(PREVIEW_WORKFLOW.read_text())
    preview_nodes = {node["name"]: node for node in preview["nodes"]}
    preview_trigger = preview_nodes["Receive Preview Request"]
    assert preview_trigger["parameters"]["authentication"] == "headerAuth"
    assert preview_trigger["parameters"]["path"] == "wpcg-social-preview"
    assert preview["meta"]["source_workflow_id"] == "7wC8Pepbxrmi1nkC"
    assert preview["meta"]["deployment_state"] == "active"
    assert "Create RobinReach Draft" not in preview_nodes
    assert "Upload Photo to RobinReach" not in preview_nodes
    assert "Normalize Preview Photo Metadata" in preview_nodes
    photo_normalizer = preview_nodes["Normalize Preview Photo Metadata"]["parameters"]["jsCode"]
    assert "application/octet-stream" not in photo_normalizer
    assert "image/jpeg" in photo_normalizer and "image/png" in photo_normalizer and "image/webp" in photo_normalizer
    assert preview["connections"]["Download Preview Photo"]["main"][0][0]["node"] == "Normalize Preview Photo Metadata"
    assert preview["connections"]["Normalize Preview Photo Metadata"]["main"][0][0]["node"] == "Compose WPCG Preview"
    assert preview_nodes["Compose WPCG Preview"]["parameters"]["options"]["passthroughBinaryImages"] is True
    vision_prompt = preview_nodes["Compose WPCG Preview"]["parameters"]["options"]["systemMessage"]
    assert "inspect it before deciding that information is missing" in vision_prompt
    assert "image_facts" in vision_prompt
    preview_guard = preview_nodes["Validate Preview Request"]["parameters"]["jsCode"]
    assert "new URL(" not in preview_guard
    assert "startsWith('https://')" in preview_guard
    assert "provider_effect: 'none'" in preview_nodes["Normalize Preview"]["parameters"]["jsCode"]

    commit = json.loads(COMMIT_WORKFLOW.read_text())
    commit_nodes = {node["name"]: node for node in commit["nodes"]}
    commit_trigger = commit_nodes["Receive Approved Draft"]
    assert commit_trigger["parameters"]["authentication"] == "headerAuth"
    assert commit_trigger["parameters"]["path"] == "wpcg-social-commit"
    assert commit["meta"]["source_workflow_id"] == "bqKhlX4b8PHpHO99"
    assert commit["meta"]["deployment_state"] == "active"
    assert commit_nodes["Create Approved RobinReach Draft"]["parameters"]["postAction"] == "draft"
    commit_guard = commit_nodes["Validate Approved Draft"]["parameters"]["jsCode"]
    assert "approved must be true" in commit_guard
    assert "$getWorkflowStaticData('global')" in commit_guard
    assert all(str(profile_id) in commit_guard for profile_id in EXPECTED_PROFILES)
    assert "schedule" not in commit_nodes["Create Approved RobinReach Draft"]["parameters"]

    for definition in (workflow, preview, commit):
        bindings = credential_bindings(definition)
        assert bindings
        assert all(set(binding) <= {"id", "name"} for binding in bindings)

    process_text = AP_PROCESS.read_text()
    assert "r2Zt6UI1xRafGg9vC9jpJ" in process_text
    assert "WPCG n8n bridge token" in process_text
    assert "value_in_git: forbidden" in process_text
    assert "runtime_version_observed: 0.82.0" in process_text
    assert "state: published_enabled" in process_text
    assert "flow_scoped_storage" in process_text
    assert "same_chat_session_pending_preview_plus_explicit_approve_command" in process_text
    assert "mobile_image_preview_no_provider_effect" in process_text
    assert "image_facts_extracted_without_retyping_visible_details" in process_text
    assert "clarification_retains_original_brief_and_attachment" in process_text
    assert "blocked_pending_connection_and_target" in process_text
    assert "request_approval_direct_message" in process_text
    assert "approved_media_draft_and_provider_readback" in process_text
    print("WPCG social publishing workflow contract: PASS")


if __name__ == "__main__":
    main()

