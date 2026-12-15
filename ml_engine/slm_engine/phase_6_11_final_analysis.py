
import json
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent

# Load previous evaluation results
with open(BASE_DIR / "phase_6_6_results.json", encoding="utf-8") as f:
    phase66 = json.load(f)

with open(BASE_DIR / "phase_6_8_prompt_evaluation_results.json", encoding="utf-8") as f:
    phase68 = json.load(f)

with open(BASE_DIR / "phase_6_10_fair_comparison_results.json", encoding="utf-8") as f:
    phase610 = json.load(f)

# Fair comparison metrics
fair66 = phase610["phase_6_6"]
fair68 = phase610["phase_6_8"]

accuracy_improvement = (
    fair68["accuracy_percent"] - fair66["accuracy_percent"]
)

speed_ratio = (
    fair68["average_latency_sec"] / fair66["average_latency_sec"]
)
print("=" * 65)
print("TRUTHLENS PHASE 6.11 - FINAL PERFORMANCE ANALYSIS")
print("=" * 65)

print("\n1. FULL EVALUATION RESULTS")
print("-" * 50)

print("Phase 6.6:")
print("Claims:", phase66["total_claims"])
print("Accuracy:", phase66["accuracy"], "%")
print("Avg Latency:", phase66["average_latency"], "sec")

print("\nPhase 6.8:")
print("Evaluated Claims:", phase68["evaluated_claims"])
print("Skipped:", phase68["skipped"])
print("Accuracy:", phase68["accuracy_percent"], "%")
print("Avg Latency:", phase68["average_latency_sec"], "sec")

print("\n2. FAIR COMPARISON (38 COMMON CLAIMS)")
print("-" * 50)

print("Phase 6.6 Accuracy:", fair66["accuracy_percent"], "%")
print("Phase 6.8 Accuracy:", fair68["accuracy_percent"], "%")

print("Phase 6.6 Correct:", fair66["correct"])
print("Phase 6.8 Correct:", fair68["correct"])

print("Phase 6.6 Wrong:", fair66["wrong"])
print("Phase 6.8 Wrong:", fair68["wrong"])

print("Accuracy Improvement:",
      round(accuracy_improvement, 2), "percentage points")

print("Phase 6.6 Latency:",
      fair66["average_latency_sec"], "sec")

print("Phase 6.8 Latency:",
      fair68["average_latency_sec"], "sec")

print("Phase 6.8 Slower by:",
      round(speed_ratio, 2), "times")

print("\n3. FINAL CONCLUSION")
print("-" * 50)

if accuracy_improvement > 0:
    print("Phase 6.8 achieved better accuracy.")
elif accuracy_improvement < 0:
    print("Phase 6.6 achieved better accuracy.")
else:
    print("Both phases achieved equal accuracy.")

print("Phase 6.6 is faster.")
print("Phase 6.8 provides higher accuracy at increased latency.")

# Save final analysis
final_results = {
    "phase": "6.11",
    "analysis": "Final Performance Analysis",
    "fair_comparison_claims": phase610["comparable_claims"],
    "phase_6_6_accuracy": fair66["accuracy_percent"],
    "phase_6_8_accuracy": fair68["accuracy_percent"],
    "accuracy_improvement_percentage_points": round(
        accuracy_improvement, 2
    ),
    "phase_6_6_latency_sec": fair66["average_latency_sec"],
    "phase_6_8_latency_sec": fair68["average_latency_sec"],
    "phase_6_8_slowdown_factor": round(speed_ratio, 2),
    "phase_6_6_correct": fair66["correct"],
    "phase_6_8_correct": fair68["correct"],
    "phase_6_6_wrong": fair66["wrong"],
    "phase_6_8_wrong": fair68["wrong"],
    "conclusion": (
        "Phase 6.8 achieved higher accuracy but required "
        "more processing time than Phase 6.6."
    )
}

output_path = BASE_DIR / "phase_6_11_final_analysis_results.json"

with open(output_path, "w", encoding="utf-8") as f:
    json.dump(final_results, f, indent=4)

print("\nFinal results saved to:")
print(output_path)

print("\nPHASE 6.11 ANALYSIS COMPLETED")
print("=" * 65)
