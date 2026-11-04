import os
import sys
import json
from flask import Flask, request, jsonify
from flask_cors import CORS

current_dir = os.path.dirname(os.path.abspath(__file__))
src_dir = os.path.join(current_dir, "src")
sys.path.append(src_dir)

from predictor import TruthLensPredictor

app = Flask(__name__)
CORS(app)

model_path = os.path.join(current_dir, "models", "fake_news_model.pkl")
vectorizer_path = os.path.join(current_dir, "models", "tfidf_vectorizer.pkl")

# Initialize and preload model in memory
print("Loading TruthLens ML artifacts into memory...")
predictor = TruthLensPredictor(model_path, vectorizer_path)
print(f"ML artifacts loaded successfully! (Vocabulary: {len(predictor.feature_names):,} features)")

@app.route("/health", methods=["GET"])
def health():
    return jsonify({
        "status": "healthy",
        "service": "TruthLens Local ML Engine",
        "model_type": "Logistic Regression + TF-IDF",
        "vocabulary_size": len(predictor.feature_names),
        "classes": ["FAKE (0)", "REAL (1)"],
        "host": "127.0.0.1:5000"
    }), 200

@app.route("/predict", methods=["POST"])
def predict():
    try:
        data = request.get_json(silent=True) or {}
        claim_text = data.get("text") or data.get("claim") or data.get("content") or ""
        result = predictor.predict(claim_text, bridge_name="flask")
        return jsonify(result), 200
    except Exception as e:
        return jsonify({
            "success": False,
            "error": f"Internal ML error: {str(e)}",
            "bridge": "flask"
        }), 500

if __name__ == "__main__":
    # Bound STRICTLY to localhost / 127.0.0.1
    print("Starting TruthLens ML Microservice on http://127.0.0.1:5000 ...")
    app.run(host="127.0.0.1", port=5000, debug=False, threaded=True)

