"""End-to-end tests on an isolated, loopback-only PHP server (stdlib only)."""
import csv
import http.cookiejar
import io
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
def check(condition, message):
    if not condition:
        raise AssertionError(message)

with tempfile.TemporaryDirectory(prefix="stepcrm-http-") as directory:
    env = dict(os.environ, CRM_DB_PATH=str(Path(directory) / "test.sqlite"), CRM_TIMEZONE="Asia/Kolkata")
    # These credentials exist only in the temporary test database.
    subprocess.run(["php", str(ROOT / "bin/install.php")], input="http-test\nexample-test-only-password\n",
                   text=True, check=True, env=env, cwd=ROOT, capture_output=True)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    base = f"http://127.0.0.1:{port}/"
    jar = http.cookiejar.CookieJar()
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    def request(path="", fields=None, opener=client):
        data = None if fields is None else urllib.parse.urlencode(fields).encode()
        req = urllib.request.Request(base + path, data=data)
        try:
            with opener.open(req, timeout=5) as response:
                return response.status, response.headers, response.read().decode("utf-8")
        except urllib.error.HTTPError as response:
            return response.code, response.headers, response.read().decode("utf-8", errors="replace")
    def token(body):
        result = re.search(r'name="csrf" value="([0-9a-f]{64})"', body)
        check(result is not None, "Missing CSRF token")
        return result.group(1)
    def session_id():
        return next((c.value for c in jar if c.name == "stepcrm_session"), None)
    with open(Path(directory) / "server.log", "w+") as log:
        server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(ROOT / "public")],
                                  cwd=ROOT, env=env, stdout=log, stderr=subprocess.STDOUT)
        try:
            for i in range(40):
                try:
                    status, headers, body = request()
                    break
                except (urllib.error.URLError, ConnectionError):
                    time.sleep(.1)
            else:
                raise AssertionError("PHP test server did not start")
            check(status == 200 and "Sign in to your CRM" in body, "Sign-in screen unavailable")
            check("frame-ancestors 'none'" in headers.get("Content-Security-Policy", ""), "Missing CSP")
            check("no-store" in headers.get("Cache-Control", ""), "Missing no-store header")
            old_session = session_id()
            csrf = token(body)
            check(request("?module=leads")[2].find("Sign in to your CRM") >= 0, "Unauthenticated list accessible")
            check(request("?action=login", {"username":"http-test", "password":"example-test-only-password"})[0] == 403, "CSRF not enforced")
            status, headers, body = request("?action=login", {"csrf":csrf,"username":"http-test","password":"example-test-only-password"})
            check(status == 200 and "Recruitment dashboard" in body, "Login failed")
            check(old_session and session_id() and old_session != session_id(), "Session identifier not rotated")
            csrf = token(body)

            def post(path, fields):
                return request(path, dict(fields, csrf=csrf))
            status, _, body = post("?module=employers&action=save", {"company_name":"Example Employer","industry":"Test Industry"})
            check(status == 200 and "Example Employer" in body, "Create employer failed")
            status, _, body = post("?module=leads&action=save", {"candidate_name":"<script>example</script>","lead_status":"new","email":"candidate@example.com"})
            check(status == 200 and "&lt;script&gt;example&lt;/script&gt;" in body, "Lead creation or escaping failed")
            check("<script>example</script>" not in body, "Unsafe HTML rendered")
            post("?module=leads&action=save", {"candidate_name":"=1+1","lead_status":"qualified"})
            status, _, body = request("?module=leads&status=qualified")
            check("=1+1" in body and "&lt;script&gt;example" not in body, "Status filter failed")
            check("No matching records" in request("?module=leads&q=" + urllib.parse.quote("' OR 1=1 --"))[2], "SQL-like search was unsafe")
            check(request("?module=leads&action=export")[0] == 404, "GET export should not be available")
            status, headers, body = post("?module=leads&status=qualified&action=export", {})
            check(status == 200 and headers.get_content_type() == "text/csv", "CSV response invalid")
            records = list(csv.reader(io.StringIO(body)))
            check(len(records) == 2 and records[1][0] == "'=1+1", "CSV formula defense or filtering failed")

            status, _, body = post("?module=requirements&action=save", {"employer_id":"1","requirement_title":"Example Role","status":"open","total_vacancies":"2"})
            check(status == 200 and "Example Role" in body, "Requirement save failed")
            status, _, body = post("?module=follow_ups&action=save", {"lead_id":"1","followup_type":"call","scheduled_at":"2000-01-01T09:00","status":"pending"})
            check(status == 200 and "Pending" in body, "Follow-up create failed")
            status, _, body = request("?module=follow_ups&due=due")
            check("2000-01-01 09:00:00" in body, "Due filter failed")
            status, _, body = post("?module=follow_ups&action=complete&id=1", {})
            check(status == 200 and "Follow-up completed." in body and "Recruitment dashboard" in body, f"Complete follow-up redirect failed (HTTP {status})")
            check("No matching records" in request("?module=follow_ups&due=due")[2], "Completed follow-up still due")
            check(request("?module=leads&action=edit&id=invalid")[0] == 400, "Invalid ID should be rejected")
            for private_path in ("storage/crm.sqlite", "src/bootstrap.php", "database/schema.sql", "index.php/storage/crm.sqlite"):
                status, _, body = request(private_path)
                check(status == 404, f"Invalid path {private_path} returned HTTP {status}")
            check(request("index.php")[0] == 200, "Direct index route failed")
            check(request("?action=logout", {"csrf":csrf})[0] == 200, "Logout failed")
            check("Sign in to your CRM" in request("?module=leads")[2], "Protected route accessible after logout")
            print("All HTTP integration tests passed.")
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
