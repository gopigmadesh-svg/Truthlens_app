
import json
import os
from datetime import datetime

# ==================================================
# PHASE 6.12 - FINAL MODEL SELECTION
# ==================================================

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

phase66_accuracy = 81.58
phase68_accuracy = 94.74

phase66_latency = 0.4506
phase68_latency = 4.6008

phase66_correct = 31
phase68_correct = 36

common_claims = 38

# --------------------------------------------------
# MODEL COMPARISON
# --------------------------------------------------

accuracy_improvement = round(
    phase68_accuracy - phase66_accuracy, 2
)

latency_ratio = round(
    phase68_latency / phase66_latency, 2
)

# --------------------------------------------------
# DEPLOYMENT DECISION
# --------------------------------------------------

selected_model = "Phase 6.8"

decision = (
    "Phase 6.8 selected for higher prediction accuracy. "
    "Phase 6.6 is retained as the faster alternative "
    "when response speed is prioritized."
)

# --------------------------------------------------
# RESULTS
# --------------------------------------------------

results = {
    "phase": "6.12",
    "title": "Final Model Selection and Deployment Decision",
    "evaluation_basis": "Fair comparison on 38 common claims",

    "phase_6_6": {
        "accuracy_percent": phase66_accuracy,
        "correct_predictions": phase66_correct,
        "average_latency_sec": phase66_latency
    },

    "phase_6_8": {
        "accuracy_percent": phase68_accuracy,
        "correct_predictions": phase68_correct,
        "average_latency_sec": phase68_latency
    },

    "comparison": {
        "accuracy_improvement_percentage_points":
            accuracy_improvement,
        "latency_ratio": latency_ratio,
        "common_claims": common_claims
    },

    "selected_model": selected_model,
    "deployment_decision": decision,

    "reason": [
        "Phase 6.8 achieved higher accuracy.",
        "Phase 6.8 made fewer incorrect predictions.",
        "Phase 6.6 provides faster inference.",
        "Model selection depends on accuracy and latency requirements."
    ],

    "generated_at": datetime.now().isoformat()
}

# --------------------------------------------------
# SAVE JSON
# --------------------------------------------------

output_file = os.path.join(
    BASE_DIR,
    "phase_6_12_model_selection_results.json"
)

with open(output_file, "w", encoding="utf-8") as f:
    json.dump(results, f, indent=4)

# --------------------------------------------------
# DISPLAY RESULTS
# --------------------------------------------------

print("=" * 65)
print("TRUTHLENS PHASE 6.12 - FINAL MODEL SELECTION")
print("=" * 65)

print("\nMODEL COMPARISON")
print("-" * 45)

print(f"Phase 6.6 Accuracy : {phase66_accuracy}%")
print(f"Phase 6.8 Accuracy : {phase68_accuracy}%")

print(f"\nPhase 6.6 Latency  : {phase66_latency} sec")
print(f"Phase 6.8 Latency  : {phase68_latency} sec")

print(f"\nAccuracy Improvement: +{accuracy_improvement} percentage points")
print(f"Latency Difference : {latency_ratio}x slower")

print("\nFINAL MODEL SELECTION")
print("-" * 45)
print(f"Selected Model: {selected_model}")
print(decision)

print("\nResults saved to:")
print(output_file)

print("\nPHASE 6.12 COMPLETED")
print("=" * 65)
