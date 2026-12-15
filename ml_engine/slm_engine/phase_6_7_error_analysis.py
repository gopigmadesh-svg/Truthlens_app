
import os
import json
from collections import Counter

# --------------------------------------------------
# PHASE 6.7 - ERROR ANALYSIS
# --------------------------------------------------

print("=" * 65)
print("TRUTHLENS PHASE 6.7 - ERROR ANALYSIS")
print("=" * 65)

# --------------------------------------------------
# LOAD PHASE 6.6 RESULTS
# --------------------------------------------------

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

RESULTS_PATH = os.path.join(
    BASE_DIR,
    "phase_6_6_results.json"
)

if not os.path.exists(RESULTS_PATH):
    print("Phase 6.6 results file not found!")
    print(RESULTS_PATH)
    exit()

with open(RESULTS_PATH, "r", encoding="utf-8") as file:
    report = json.load(file)

results = report.get("results", [])

print("Previous evaluation results loaded successfully!")
print("Total records:", len(results))

# --------------------------------------------------
# IDENTIFY WRONG PREDICTIONS
# --------------------------------------------------

wrong_results = [
    item for item in results
    if item.get("correct") is False
]

correct_results = [
    item for item in results
    if item.get("correct") is True
]

print("\nEvaluation Overview")
print("-" * 45)
print("Total Claims :", len(results))
print("Correct      :", len(correct_results))
print("Wrong       :", len(wrong_results))

# --------------------------------------------------
# WRONG PREDICTION DETAILS
# --------------------------------------------------

print("\nWRONG PREDICTIONS")
print("-" * 65)

for item in wrong_results:

    print("\nClaim ID:", item.get("id"))
    print("Expected :", item.get("expected"))
    print("Predicted:", item.get("predicted"))
    print("Response :", item.get("response"))

# --------------------------------------------------
# CONFUSION ANALYSIS
# --------------------------------------------------

confusion = Counter(
    (
        item.get("expected"),
        item.get("predicted")
    )
    for item in wrong_results
)

print("\nError Pattern Analysis")
print("-" * 45)

for (expected, predicted), count in confusion.items():
    print(
        f"Expected {expected} -> Predicted {predicted}: {count}"
    )

# --------------------------------------------------
# ERROR CATEGORY SUMMARY
# --------------------------------------------------

expected_errors = Counter(
    item.get("expected")
    for item in wrong_results
)

predicted_errors = Counter(
    item.get("predicted")
    for item in wrong_results
)

print("\nWrong Expected Labels")
print("-" * 45)

for label, count in expected_errors.items():
    print(f"{label}: {count}")

print("\nWrong Predicted Labels")
print("-" * 45)

for label, count in predicted_errors.items():
    print(f"{label}: {count}")

# --------------------------------------------------
# SAVE ERROR ANALYSIS
# --------------------------------------------------

error_report = {
    "phase": "6.7",
    "total_claims": len(results),
    "correct_predictions": len(correct_results),
    "wrong_predictions": len(wrong_results),
    "wrong_claims": wrong_results,
    "confusion_patterns": [
        {
            "expected": expected,
            "predicted": predicted,
            "count": count
        }
        for (expected, predicted), count in confusion.items()
    ],
    "expected_label_errors": dict(expected_errors),
    "predicted_label_errors": dict(predicted_errors)
}

OUTPUT_PATH = os.path.join(
    BASE_DIR,
    "phase_6_7_error_analysis.json"
)

with open(OUTPUT_PATH, "w", encoding="utf-8") as file:
    json.dump(
        error_report,
        file,
        indent=4,
        ensure_ascii=False
    )

print("\nError analysis saved successfully!")
print("File:", OUTPUT_PATH)

print("\nPHASE 6.7 COMPLETED")
print("=" * 65)
