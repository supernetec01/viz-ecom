"""Loopback-only smoke check for the dedicated Docker demo; stdlib only."""
import argparse
import html
import http.cookiejar
import json
import re
import subprocess
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def settings():
    return dict(line.split("=", 1) for line in (ROOT / ".env.docker").read_text(encoding="utf-8").splitlines() if "=" in line and not line.startswith("#"))


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--submit", action="store_true", help="Submit one synthetic application to the isolated demo")
    parser.add_argument("--submit-twice", action="store_true", help="Verify two independent forms with the approved repeated local dummy captcha")
    args = parser.parse_args()
    env = settings()
    port = int(env.get("DEMO_PORT", "8080"))
    mail_port = int(env.get("DEMO_MAIL_PORT", "8025"))
    base = f"http://localhost:{port}"
    command = ["docker", "compose", "--env-file", str(ROOT / ".env.docker"), "-f", str(ROOT / "compose.demo.yaml")]
    config = json.loads(subprocess.check_output(command + ["config", "--format", "json"], cwd=ROOT, text=True))
    privileged = [name for name, service in config["services"].items() if service.get("privileged")]
    assert privileged == ["sandbox"], "Only the approved isolated sandbox daemon may be privileged"
    for name, service in config["services"].items():
        for volume in service.get("volumes", []):
            assert "docker.sock" not in str(volume.get("source", "")), "Host Docker socket must never be mounted"
        for published in service.get("ports", []):
            assert published.get("host_ip") == "127.0.0.1", "Demo ports must be loopback-only"
    assert not config["services"]["database"].get("ports"), "Database must not be published"
    runtime = config["services"]["web"]["environment"]
    assert runtime["APP_ENV"] == "local" and runtime["DOCKER_DEMO"] == "true"
    for key in ["PDF_PRODUCTION_ENABLED", "MAINTENANCE_PRODUCTION_DELETE_ENABLED", "LEGAL_DELETION_PRODUCTION_ENABLED"]:
        assert runtime[key] == "false", "Production gate must remain disabled"
    jar = http.cookiejar.CookieJar()
    browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

    def get(path, client=browser):
        with client.open(base + path, timeout=30) as response:
            return response.geturl(), response.read().decode("utf-8"), response.headers

    def token(body, name="_token"):
        match = re.search(r'name="' + re.escape(name) + r'"[^>]*value="([^"]+)"', body)
        assert match, "Expected server-generated form token"
        return html.unescape(match[1])

    def post(path, data, client=browser):
        request = urllib.request.Request(base + path, data=urllib.parse.urlencode(data).encode(), headers={"Content-Type": "application/x-www-form-urlencoded"})
        with client.open(request, timeout=90) as response:
            return response.geturl(), response.read().decode("utf-8")

    _, public, _ = get("/viec-lam")
    assert "Vị trí Demo" in public, "Seeded jobs must be public"
    _, login, _ = get("/login")
    destination, dashboard = post("/login", {"_token": token(login), "email": "employer@viz-ecom.test", "password": env["DEMO_PASSWORD"]})
    assert destination.endswith("/app/tong-quan-tuyen-dung") and "Tổng quan tuyển dụng" in dashboard
    assert "Hồ sơ trạng thái Mới" in dashboard and "Yêu cầu mở hồ sơ" in dashboard
    _, _, headers = get("/app/tong-quan-tuyen-dung")
    assert "no-store" in headers.get("Cache-Control", "")
    mail_guest = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    _, forgot, _ = get("/forgot-password", mail_guest)
    post("/forgot-password", {"_token": token(forgot), "email": "employer@viz-ecom.test"}, mail_guest)
    with urllib.request.urlopen(f"http://localhost:{mail_port}/api/v1/messages", timeout=10) as response:
        messages = json.load(response)
    assert messages.get("total", 0) > 0, "Reset email must reach the demo inbox"
    if args.submit or args.submit_twice:
        import secrets
        guest = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        link = html.unescape(re.search(r'href="(http://localhost:[0-9]+/viec-lam/[^"]+)"', public)[1])
        for _ in range(2 if args.submit_twice else 1):
            _, application, _ = get(urllib.parse.urlsplit(link).path, guest)
            job_id = re.search(r'action="[^"]*/ung-tuyen/([0-9]+)"', application)[1]
            destination, _ = post("/ung-tuyen/" + job_id, {"_token": token(application), "submission_token": token(application, "submission_token"),
                "full_name": "Ứng viên Docker Demo", "phone": "090" + str(secrets.randbelow(10000000)).zfill(7),
                "consent": "1", "cf-turnstile-response": "XXXX.DUMMY.TOKEN.XXXX"}, guest)
            assert destination.endswith("/cam-on-ung-tuyen"), "Guest application must succeed with official dummy captcha"
        _, dashboard, _ = get("/app/tong-quan-tuyen-dung")
        assert "Ứng viên Docker Demo" not in dashboard, "Dashboard must not contain applicant identity"
    print(json.dumps({"compose_isolation": "passed", "public_jobs": "passed", "employer_login_dashboard": "passed", "mailpit_delivery": "passed", "guest_submission": "passed" if args.submit or args.submit_twice else "not_run"}))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        # Never echo credentials, HTML, email bodies, form tokens, or applicant data.
        detail = str(error) if isinstance(error, AssertionError) else type(error).__name__
        raise SystemExit("Demo smoke failed: " + detail) from None
