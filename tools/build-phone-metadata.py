"""Generate the form phone-validation data from libphonenumber's territory XML."""

import argparse
import json
import re
import xml.etree.ElementTree as ET
from pathlib import Path


NUMBER_TYPES = (
    "fixedLine", "mobile", "tollFree", "premiumRate", "sharedCost",
    "personalNumber", "voip", "pager", "uan", "voicemail",
)


def compact(pattern):
    return re.sub(r"\s+", "", pattern or "")


def display_rules(territory):
    rules = []
    for node in territory.findall("availableFormats/numberFormat"):
        pattern = compact(node.get("pattern"))
        groups = re.findall(r"\((\\d(?:\{[0-9,]+\})?)\)", pattern)
        if not groups or "".join(f"({group})" for group in groups) != pattern:
            continue
        expected = "".join(f"${index + 1}" for index in range(len(groups)))
        for candidate in (node.findtext("format"), node.findtext("intlFormat")):
            if candidate and re.sub(r"[ ().-]", "", candidate) == expected:
                template = candidate
                break
        else:
            continue
        widths = []
        for group in groups:
            sizes = [int(size) for size in re.findall(r"[0-9]+", group)] or [1]
            widths.append([sizes[0], sizes[-1]])
        rules.append((pattern, widths, template, [compact(lead.text) for lead in node.findall("leadingDigits")]))
    return rules


def example_text(number, rules, calling_code):
    if calling_code == "1" and len(number) == 10:
        return f"({number[:3]}) {number[3:6]}-{number[6:]}"
    for pattern, _, template, leading in rules:
        if leading and not re.match(leading[-1], number):
            continue
        match = re.fullmatch(pattern, number)
        if match:
            return re.sub(r"\$(\d+)", lambda token: match.group(int(token[1])), template)
    return number


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("xml", type=Path, help="Upstream resources/PhoneNumberMetadata.xml")
args = parser.parse_args()
territories = ET.parse(args.xml).findall("./territories/territory")
formats = {item.attrib["id"]: display_rules(item) for item in territories if len(item.attrib["id"]) == 2}
main_regions = {
    item.attrib["countryCode"]: item.attrib["id"]
    for item in territories if item.get("mainCountryForCode") == "true"
}
regions = {}
for territory in territories:
    code = territory.attrib["id"]
    if len(code) != 2:
        continue
    patterns = sorted({
        compact(territory.findtext(f"{kind}/nationalNumberPattern"))
        for kind in NUMBER_TYPES
    } - {""})
    general = compact(territory.findtext("generalDesc/nationalNumberPattern"))
    if not general or not patterns:
        continue
    calling_code = territory.attrib["countryCode"]
    display_region = code if formats[code] else main_regions.get(calling_code, code)
    samples = {"CA": "4165550100", "US": "2025550100"}
    example = samples.get(code) or territory.findtext("mobile/exampleNumber") or territory.findtext("fixedLine/exampleNumber") or ""
    ceiling = 15 - len(calling_code)
    national_lengths = [
        int(length)
        for kind in NUMBER_TYPES
        for node in territory.findall(f"{kind}/possibleLengths")
        for length in re.findall(r"[0-9]+", node.get("national", ""))
    ]
    regions[code] = {
        "code": calling_code,
        "display": display_region,
        "example": example_text(example, formats[display_region], calling_code),
        "general": general,
        "max": min(ceiling, max(national_lengths, default=ceiling)),
        "patterns": patterns,
        "prefix": compact(territory.get("nationalPrefixForParsing") or territory.get("nationalPrefix")),
        "transform": compact(territory.get("nationalPrefixTransformRule")),
    }
    prefix = territory.get("nationalPrefix", "")
    if calling_code != "1" and prefix.isascii() and prefix.isdecimal():
        regions[code]["trunk"] = prefix
    if formats[code] and calling_code != "1":
        regions[code]["formats"] = [rule[1:] for rule in formats[code]]

destination = Path(__file__).resolve().parents[1] / "assets" / "vendor" / "phone-numbering-plans" / "regions.json"
destination.write_text(json.dumps(regions, indent=2, sort_keys=True) + "\n", encoding="utf-8")
