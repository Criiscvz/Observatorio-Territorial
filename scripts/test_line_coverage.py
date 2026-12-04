import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


class LineCoverageTest(unittest.TestCase):
    def report(self, report_format, content, *options):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "report"
            path.write_text(content, encoding="utf-8")
            return subprocess.run(
                [sys.executable, Path(__file__).with_name("report-line-coverage.py"), report_format, path, *options],
                capture_output=True,
                text=True,
                check=False,
            )

    def test_vitest_reads_aggregate_lines_and_reports_without_a_minimum(self):
        report = json.dumps({"total": {"lines": {"total": 10, "covered": 2}, "statements": {"total": 10, "covered": 8}}})
        result = self.report("vitest", report)
        self.assertEqual(result.returncode, 0)
        self.assertIn("20.00% (2/10)", result.stdout)

    def test_clover_reads_the_project_totals_and_passes_at_the_exact_minimum(self):
        report = ('<coverage><project><file><metrics statements="20" coveredstatements="3"/></file>'
                  '<metrics statements="100" coveredstatements="64"/></project></coverage>')
        result = self.report("clover", report, "--minimum", "64")
        self.assertEqual(result.returncode, 0)
        self.assertIn("64.00% (64/100). Minimum: 64%. Passed.", result.stdout)

    def test_a_percentage_that_rounds_up_cannot_pass(self):
        report = json.dumps({"total": {"lines": {"total": 20001, "covered": 13800}}})
        result = self.report("vitest", report, "--minimum", "69")
        self.assertEqual(result.returncode, 1)
        self.assertIn("69.00% (13800/20001). Minimum: 69%. Below minimum.", result.stdout)

    def test_invalid_reports_fail(self):
        for report_format, report in [
            ("vitest", "not json"),
            ("vitest", '{"total":{"lines":{"covered":0,"total":0}}}'),
            ("vitest", '{"total":{"lines":{"covered":2,"total":1}}}'),
            ("clover", "<coverage></coverage>"),
        ]:
            with self.subTest(report_format=report_format, report=report):
                result = self.report(report_format, report)
                self.assertEqual(result.returncode, 1)
                self.assertIn("Invalid coverage report", result.stderr)


if __name__ == "__main__":
    unittest.main()
