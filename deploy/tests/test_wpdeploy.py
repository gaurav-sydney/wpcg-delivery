"""AC-C2: tag-triggered deploys to WPCG staging (and prod behind a protected environment), with verify and
rollback by redeploying the previous tag, runnable from this repo alone."""
import pathlib
import sys

import pytest
import yaml

REPO = pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / "deploy"))

import wpdeploy  # noqa: E402


def workflow(name: str) -> pathlib.Path:
    """The workflow file: deploy/ci/<name> while it waits to be moved into .github/workflows (the delivery token
    cannot push workflow files), else .github/workflows/<name>."""
    pending = REPO / "deploy/ci" / name
    return pending if pending.exists() else REPO / ".github/workflows" / name


def test_ac_c2_tag_names_the_environment():
    assert wpdeploy.parse_tag("deploy/staging/20261222-1") == "staging"
    assert wpdeploy.parse_tag("refs/tags/deploy/prod/20261222-1") == "prod"
    for bad in ["v1.0.0", "deploy/qa/1", "deploy/staging/", "deploy/staging/a b", "deploy/prod"]:
        with pytest.raises(wpdeploy.DeployError):
            wpdeploy.parse_tag(bad)


def test_ac_c2_previous_tag_is_the_one_deployed_before_in_the_same_environment():
    tags = ["deploy/staging/1", "deploy/prod/1", "deploy/staging/2", "deploy/staging/3"]   # oldest first
    assert wpdeploy.previous_tag(tags, "deploy/staging/3") == "deploy/staging/2"
    assert wpdeploy.previous_tag(tags, "deploy/staging/1") is None
    assert wpdeploy.previous_tag(tags, "deploy/prod/1") is None


def test_ac_c2_environments_come_from_the_context_pack():
    envs = wpdeploy.load_environments()
    st, prod = envs["staging"], envs["prod"]
    assert st.host == "darkorchid-swallow-433462.hostingersite.com"
    assert st.wp_path.endswith("domains/darkorchid-swallow-433462.hostingersite.com/public_html")
    assert prod.host == "wentworthpointcommunitygroup.com.au"
    assert st.github_environment == "wpcg-staging" and prod.github_environment == "wpcg-prod"


def test_ac_c2_prod_only_from_the_protected_ci_job():
    prod = wpdeploy.load_environments()["prod"]
    with pytest.raises(wpdeploy.DeployError, match="prod"):
        wpdeploy.check_may_deploy(prod, "deploy/prod/1", env={})
    with pytest.raises(wpdeploy.DeployError):
        wpdeploy.check_may_deploy(prod, "deploy/prod/1", env={"GITHUB_ACTIONS": "true", "WPCG_DEPLOY_ENVIRONMENT": "wpcg-staging"})
    wpdeploy.check_may_deploy(prod, "deploy/prod/1", env={"GITHUB_ACTIONS": "true", "WPCG_DEPLOY_ENVIRONMENT": "wpcg-prod"})
    staging = wpdeploy.load_environments()["staging"]
    wpdeploy.check_may_deploy(staging, "deploy/staging/1", env={})
    with pytest.raises(wpdeploy.DeployError):
        wpdeploy.check_may_deploy(staging, "deploy/prod/1", env={})   # a prod tag never deploys to staging, and back


def test_ac_c2_no_downgrade_unless_rolling_back():
    assert wpdeploy.version_tuple("0.3.10") > wpdeploy.version_tuple("0.3.4")
    with pytest.raises(wpdeploy.DeployError, match="downgrade"):
        wpdeploy.check_version("0.3.3", running="0.3.4", rollback=False)
    wpdeploy.check_version("0.3.3", running="0.3.4", rollback=True)
    wpdeploy.check_version("0.3.4", running="0.3.4", rollback=False)
    wpdeploy.check_version("0.3.4", running="none", rollback=False)


def test_ac_c2_never_installs_a_licensed_plugin():
    envs = wpdeploy.load_environments()
    for unit in wpdeploy.load_units():
        assert unit.slug not in envs["staging"].licensed_plugins
    with pytest.raises(wpdeploy.DeployError, match="licensed"):
        wpdeploy.check_not_licensed("profilepress-pro", envs["staging"])


def test_ac_c2_remote_script_guards_the_host_and_backs_up_first():
    st = wpdeploy.load_environments()["staging"]
    script = wpdeploy.remote_script()
    assert "siteurl" in script and "REFUSING" in script
    assert script.index("mysqldump") < script.index("plugin install")
    assert "sha256sum" in script
    args = wpdeploy.remote_args(st, "deploy/staging/1", "abc1234", "fx-agentic-wpcg", "0.3.4", "/tmp/x.zip", rollback=False)
    assert st.host in args and st.wp_path in args


def test_ac_c2_dry_run_touches_nothing(capsys):
    calls = []
    rc = wpdeploy.main(["deploy", "--tag", "deploy/staging/test-dry-run", "--dry-run"], runner=lambda *a, **k: calls.append(a))
    out = capsys.readouterr().out
    assert rc == 0 and calls == []
    for word in ["guard", "backup", "install", "verify", "rollback"]:
        assert word in out.lower()


def _deploy_wf():
    return yaml.safe_load(workflow("deploy.yml").read_text())


def test_ac_c2_workflow_is_triggered_by_deploy_tags():
    wf = _deploy_wf()
    on = wf.get("on", wf.get(True))
    assert set(on["push"]["tags"]) == {"deploy/staging/**", "deploy/prod/**"}
    inputs = on["workflow_dispatch"]["inputs"]
    assert "tag" in inputs and inputs["dry_run"]["type"] == "boolean"


def test_ac_c2_workflow_tests_verifies_and_rolls_back():
    wf = _deploy_wf()
    text = workflow("deploy.yml").read_text()
    jobs = wf["jobs"]
    assert {"resolve", "test", "staging", "prod"} <= set(jobs)
    assert jobs["prod"]["environment"]["name"] == "wpcg-prod"
    assert jobs["staging"]["environment"]["name"] == "wpcg-staging"
    for job in ("staging", "prod"):
        names = " ".join(s.get("name", "") for s in jobs[job]["steps"]).lower()
        assert "verify" in names and "rollback" in names
    assert "~/fractedge" not in text and "~/community-ops" not in text and "|| true" not in text


def test_ac_c2_each_step_gets_only_its_own_secrets():
    wf = _deploy_wf()
    for name, job in wf["jobs"].items():
        assert "env" not in job or not any("secrets." in str(v) for v in job["env"].values()), name
        if name not in ("staging", "prod"):
            assert "secrets." not in yaml.safe_dump(job), f"job {name} reads a secret"


def test_ac_c2_prod_needs_the_same_commit_verified_on_staging():
    assert wpdeploy.verified_tag_name("deploy/staging/20261222-1-abc") == "verified/staging/20261222-1-abc"
    with pytest.raises(wpdeploy.DeployError, match="verified on staging"):
        wpdeploy.check_verified_on_staging("0" * 40, tags_at_commit=[])
    wpdeploy.check_verified_on_staging("0" * 40, tags_at_commit=["verified/staging/20261222-1-abc"])
    text = workflow("deploy.yml").read_text()
    assert "verified/staging/" in text


def test_ac_c2_the_tag_must_be_pushed_before_anything_changes():
    st = wpdeploy.load_environments()["staging"]
    prod = wpdeploy.load_environments()["prod"]
    with pytest.raises(wpdeploy.DeployError, match="push"):
        wpdeploy.check_pushed(st, "deploy/staging/1", on_origin=False, rehearsal=False)
    wpdeploy.check_pushed(st, "deploy/staging/1", on_origin=True, rehearsal=False)
    # A staging rehearsal (a delivery session proving the scripts) may use a local tag named rehearsal-*; never prod.
    wpdeploy.check_pushed(st, "deploy/staging/rehearsal-1", on_origin=False, rehearsal=True)
    with pytest.raises(wpdeploy.DeployError, match="rehearsal-"):
        wpdeploy.check_pushed(st, "deploy/staging/1", on_origin=False, rehearsal=True)
    with pytest.raises(wpdeploy.DeployError, match="prod"):
        wpdeploy.check_pushed(prod, "deploy/prod/rehearsal-1", on_origin=False, rehearsal=True)
