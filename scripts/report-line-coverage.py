import argparse
import json
import xml.etree.ElementTree as ET
from pathlib import Path


def line_counts(report_format, path):
    if report_format == "vitest":
        lines = json.loads(path.read_text(encoding="utf-8"))["total"]["lines"]
        return lines["covered"], lines["total"]

    metrics = ET.parse(path).find("./project/metrics")
    if metrics is None:
        raise ValueError("Clover project metrics are missing.")
    return int(metrics.attrib["coveredstatements"]), int(metrics.attrib["statements"])


def main():
    parser = argparse.ArgumentParser(description="Summarize aggregate line coverage.")
    parser.add_argument("format", choices=["vitest", "clover"])
    parser.add_argument("report", type=Path)
    parser.add_argument("--minimum", type=int, metavar="PERCENT")
    args = parser.parse_args()
    if args.minimum is not None and not 1 <= args.minimum <= 100:
        parser.error("--minimum must be an integer from 1 to 100.")

    try:
        covered, total = line_counts(args.format, args.report)
        if type(covered) is not int or type(total) is not int or not 0 <= covered <= total or total == 0:
            raise ValueError("The report must contain valid line counts and a nonzero total.")
    except (OSError, ValueError, KeyError, TypeError, ET.ParseError) as error:
        parser.exit(1, f"Invalid coverage report: {error}\n")

    suite = "Angular" if args.format == "vitest" else "Laravel (SQLite and MongoDB)"
    summary = f"- **{suite}** line coverage: {100 * covered / total:.2f}% ({covered}/{total})."
    if args.minimum is None:
        print(summary)
        return 0

    # Compare counts so a percentage rounded up for display cannot pass the gate.
    passed = 100 * covered >= args.minimum * total
    print(f"{summary} Minimum: {args.minimum}%. {'Passed' if passed else 'Below minimum'}.")
    return 0 if passed else 1


if __name__ == "__main__":
    raise SystemExit(main())
