
import os
import json
from datetime import datetime

# =========================================================
# TRUTHLENS PHASE 6.13 - FINAL VALIDATION
# =========================================================

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

INPUT_FILE = os.path.join(
    BASE_DIR,
    "phase_6_12_model_selection_results.json"
)

OUTPUT_FILE = os.path.join(
    BASE_DIR,
    "phase_6_13_final_validation_results.json"
)

print("=" * 65)
print("TRUTHLENS PHASE 6.13 - FINAL VALIDATION")
print("=" * 65)


# ---------------------------------------------------------
# LOAD PHASE 6.12 RESULTS
# ---------------------------------------------------------

if not os.path.exists(INPUT_FILE):
    print("\nERROR: Phase 6.12 result file not found.")
    print(INPUT_FILE)
    raise SystemExit(1)

with open(INPUT_FILE, "r", encoding="utf-8") as f:
    data = json.load(f)

phase66 = data["phase_6_6"]
phase68 = data["phase_6_8"]
comparison = data["comparison"]


# ---------------------------------------------------------
# EXTRACT ACTUAL VALUES
# ---------------------------------------------------------

accuracy66 = phase66["accuracy_percent"]
accuracy68 = phase68["accuracy_percent"]

correct66 = phase66["correct_predictions"]
correct68 = phase68["correct_predictions"]

latency66 = phase66["average_latency_sec"]
latency68 = phase68["average_latency_sec"]

common_claims = comparison["common_claims"]

# ---------------------------------------------------------
# RECALCULATE METRICS
# ---------------------------------------------------------

calculated_accuracy66 = round(
    (correct66 / common_claims) * 100, 2
)

calculated_accuracy68 = round(
    (correct68 / common_claims) * 100, 2
)

calculated_improvement = round(
    accuracy68 - accuracy66, 2
)

calculated_latency_ratio = round(
    latency68 / latency66, 2
)

# ---------------------------------------------------------
# VALIDATION CHECKS
# ---------------------------------------------------------

checks = {}

checks["phase_6_6_accuracy_correct"] = (
    accuracy66 == calculated_accuracy66
)

checks["phase_6_8_accuracy_correct"] = (
    accuracy68 == calculated_accuracy68
)

checks["accuracy_improvement_correct"] = (
    comparison["accuracy_improvement_percentage_points"]
    == calculated_improvement
)

checks["latency_ratio_correct"] = (
    comparison["latency_ratio"]
    == calculated_latency_ratio
)

checks["phase_6_8_has_higher_accuracy"] = (
    accuracy68 > accuracy66
)

checks["phase_6_8_has_more_correct_predictions"] = (
    correct68 > correct66
)

checks["common_claim_count_valid"] = (
    common_claims > 0
    and correct66 <= common_claims
    and correct68 <= common_claims
)

# Derive selection instead of manually assigning it
if accuracy68 > accuracy66:
    expected_selection = "Phase 6.8"
elif accuracy66 > accuracy68:
    expected_selection = "Phase 6.6"
else:
    expected_selection = "Tie - further evaluation required"

checks["selected_model_matches_metrics"] = (
    data["selected_model"] == expected_selection
)

# ---------------------------------------------------------
# DISPLAY VALIDATION
# ---------------------------------------------------------

print("\nMETRIC VALIDATION")
print("-" * 45)

print(f"Common Claims       : {common_claims}")

print(f"\nPhase 6.6")
print(f"Accuracy           : {accuracy66}%")
print(f"Calculated Accuracy : {calculated_accuracy66}%")
print(f"Correct           : {correct66}")
print(f"Latency           : {latency66} sec")

print(f"\nPhase 6.8")
print(f"Accuracy           : {accuracy68}%")
print(f"Calculated Accuracy : {calculated_accuracy68}%")
print(f"Correct           : {correct68}")
print(f"Latency            : {latency68} sec")

print(f"\nAccuracy Improvement: +{calculated_improvement} pp")
print(f"Latency Ratio      : {calculated_latency_ratio}x")

print("\nINDIVIDUAL CHECKS")
print("-" * 45)

for name, result in checks.items():
    status = "PASS" if result else "FAIL"
    print(f"{name:<42}: {status}")

# ---------------------------------------------------------
# FINAL STATUS
# ---------------------------------------------------------

all_checks_passed = all(checks.values())

validation_status = (
    "PASS"
    if all_checks_passed
    else "FAIL"
)

print("\nFINAL VALIDATION")
print("-" * 45)

print(f"Selected Model : {data['selected_model']}")
print(f"Validation    : {validation_status}")

# ---------------------------------------------------------
# SAVE RESULTS
# ---------------------------------------------------------

validation_result = {
    "phase": "6.13",
    "title": "Final Model Validation",
    "timestamp": datetime.now().isoformat(),

    "validation_basis": (
        "Validation of Phase 6.12 saved fair-comparison metrics"
    ),

    "common_claims": common_claims,

    "metrics": {
        "phase_6_6": {
            "accuracy_percent": accuracy66,
            "calculated_accuracy_percent": calculated_accuracy66,
            "correct_predictions": correct66,
            "average_latency_sec": latency66
        },
        "phase_6_8": {
            "accuracy_percent": accuracy68,
            "calculated_accuracy_percent": calculated_accuracy68,
            "correct_predictions": correct68,
            "average_latency_sec": latency68
        }
    },

    "comparison": {
        "accuracy_improvement_percentage_points": calculated_improvement,
        "latency_ratio": calculated_latency_ratio
    },

    "selected_model": data["selected_model"],
    "expected_selection": expected_selection,

    "checks": checks,
    "all_checks_passed": all_checks_passed,

    "validation_status": validation_status,

    "limitations": [
        "This phase validates saved Phase 6.12 metrics.",
        "It does not rerun model predictions.",
        "It does not independently evaluate the original dataset.",
        "It is not an independent reproduction of the experiment."
    ]
}

with open(OUTPUT_FILE, "w", encoding="utf-8") as f:
    json.dump(validation_result, f, indent=4)

print("\nResults saved to:")
print(OUTPUT_FILE)

print("\nPHASE 6.13 COMPLETED")
print("=" * 65)
