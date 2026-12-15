
import json
import os
from datetime import datetime

# =====================================================
# TRUTHLENS PHASE 6.13
# FINAL EVALUATION REPORT
# =====================================================

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

# -----------------------------------------------------
# PHASE 6.6 RESULTS
# -----------------------------------------------------

phase66 = {
    "total_claims": 50,
    "accuracy_percent": 80.00,
    "fair_comparison_accuracy_percent": 81.58,
    "fair_correct": 31,
    "fair_wrong": 7,
    "average_latency_sec": 0.4305,
    "fair_average_latency_sec": 0.4506
}

# -----------------------------------------------------
# PHASE 6.8 RESULTS
# -----------------------------------------------------

phase68 = {
    "evaluated_claims": 39,
    "skipped_claims": 11,
    "accuracy_percent": 92.31,
    "fair_comparison_accuracy_percent": 94.74,
    "fair_correct": 36,
    "fair_wrong": 2,
    "average_latency_sec": 4.5311,
    "fair_average_latency_sec": 4.6008
}

# -----------------------------------------------------
# FAIR COMPARISON
# -----------------------------------------------------

common_claims = 38

accuracy_improvement = round(
    phase68["fair_comparison_accuracy_percent"]
    - phase66["fair_comparison_accuracy_percent"],
    2
)

latency_ratio = round(
    phase68["fair_average_latency_sec"]
    / phase66["fair_average_latency_sec"],
    2
)

# -----------------------------------------------------
# FINAL SELECTION
# -----------------------------------------------------

selected_model = "Phase 6.8"

conclusion = (
    "Phase 6.8 achieved higher accuracy on the common "
    "evaluation claims, while Phase 6.6 provided faster inference. "
    "Phase 6.8 is selected when prediction accuracy is prioritized, "
    "and Phase 6.6 remains a faster alternative."
)

# -----------------------------------------------------
# FINAL REPORT DATA
# -----------------------------------------------------

report = {
    "project": "TruthLens Misinformation Checker",
    "phase": "6.13",
    "report_title": "Final Evaluation Report and Results Consolidation",

    "phase_6_6": phase66,
    "phase_6_8": phase68,

    "fair_comparison": {
        "common_claims": common_claims,
        "phase_6_6_accuracy_percent": 81.58,
        "phase_6_8_accuracy_percent": 94.74,
        "phase_6_6_correct": 31,
        "phase_6_8_correct": 36,
        "phase_6_6_wrong": 7,
        "phase_6_8_wrong": 2,
        "accuracy_improvement_percentage_points":
            accuracy_improvement,
        "phase_6_6_latency_sec": 0.4506,
        "phase_6_8_latency_sec": 4.6008,
        "latency_ratio": latency_ratio
    },

    "selected_model": selected_model,
    "selection_reason": [
        "Higher accuracy in the fair comparison",
        "Fewer incorrect predictions in the common claims",
        "Accuracy prioritized over inference speed"
    ],

    "final_conclusion": conclusion,

    "report_generated_at": datetime.now().isoformat()
}

# -----------------------------------------------------
# SAVE JSON REPORT
# -----------------------------------------------------

json_path = os.path.join(
    BASE_DIR,
    "phase_6_13_final_report.json"
)

with open(json_path, "w", encoding="utf-8") as file:
    json.dump(report, file, indent=4)

# -----------------------------------------------------
# SAVE TEXT REPORT
# -----------------------------------------------------

txt_path = os.path.join(
    BASE_DIR,
    "phase_6_13_final_report.txt"
)

with open(txt_path, "w", encoding="utf-8") as file:

    file.write("=" * 65 + "\n")
    file.write("TRUTHLENS FINAL EVALUATION REPORT\n")
    file.write("=" * 65 + "\n\n")

    file.write("PHASE 6.6 RESULTS\n")
    file.write("-" * 40 + "\n")
    file.write("Total Claims: 50\n")
    file.write("Full Accuracy: 80.00%\n")
    file.write("Average Latency: 0.4305 sec\n\n")

    file.write("PHASE 6.8 RESULTS\n")
    file.write("-" * 40 + "\n")
    file.write("Evaluated Claims: 39\n")
    file.write("Skipped Claims: 11\n")
    file.write("Full Accuracy: 92.31%\n")
    file.write("Average Latency: 4.5311 sec\n\n")

    file.write("FAIR COMPARISON - 38 COMMON CLAIMS\n")
    file.write("-" * 40 + "\n")
    file.write("Phase 6.6 Accuracy: 81.58%\n")
    file.write("Phase 6.8 Accuracy: 94.74%\n")
    file.write("Phase 6.6 Correct: 31\n")
    file.write("Phase 6.8 Correct: 36\n")
    file.write("Phase 6.6 Wrong: 7\n")
    file.write("Phase 6.8 Wrong: 2\n")
    file.write(
        f"Accuracy Improvement: +{accuracy_improvement} percentage points\n"
    )
    file.write(f"Latency Ratio: {latency_ratio}x\n\n")

    file.write("FINAL MODEL SELECTION\n")
    file.write("-" * 40 + "\n")
    file.write(f"Selected Model: {selected_model}\n\n")
    file.write(conclusion + "\n\n")

    file.write("=" * 65 + "\n")
    file.write("PHASE 6.13 COMPLETED\n")
    file.write("=" * 65 + "\n")

# -----------------------------------------------------
# DISPLAY
# -----------------------------------------------------

print("=" * 65)
print("TRUTHLENS PHASE 6.13 - FINAL EVALUATION REPORT")
print("=" * 65)

print("\nPHASE 6.6 FULL RESULTS")
print(f"Accuracy      : {phase66['accuracy_percent']}%")
print(f"Claims       : {phase66['total_claims']}")
print(f"Avg Latency  : {phase66['average_latency_sec']} sec")

print("\nPHASE 6.8 FULL RESULTS")
print(f"Accuracy      : {phase68['accuracy_percent']}%")
print(f"Evaluated    : {phase68['evaluated_claims']}")
print(f"Skipped      : {phase68['skipped_claims']}")
print(f"Avg Latency  : {phase68['average_latency_sec']} sec")

print("\nFAIR COMPARISON")
print(f"Common Claims       : {common_claims}")
print(f"Phase 6.6 Accuracy  : 81.58%")
print(f"Phase 6.8 Accuracy  : 94.74%")
print(f"Accuracy Improvement: +{accuracy_improvement} percentage points")
print(f"Latency Ratio      : {latency_ratio}x")

print("\nSELECTED MODEL")
print(f"Model: {selected_model}")
print(conclusion)

print("\nReports saved:")
print(json_path)
print(txt_path)

print("\nPHASE 6.13 COMPLETED")
print("=" * 65)
