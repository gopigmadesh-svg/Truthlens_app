import os
import sys
import json

# Ensure parent directory is in path
current_dir = os.path.dirname(os.path.abspath(__file__))
ml_engine_dir = os.path.dirname(current_dir)
sys.path.append(current_dir)

from predictor import TruthLensPredictor

def main():
    # Model artifact paths
    model_path = os.path.join(ml_engine_dir, "models", "fake_news_model.pkl")
    vectorizer_path = os.path.join(ml_engine_dir, "models", "tfidf_vectorizer.pkl")

    try:
        predictor = TruthLensPredictor(model_path, vectorizer_path)
    except Exception as e:
        print(json.dumps({
            "success": False,
            "error": f"Failed to initialize ML model: {str(e)}",
            "bridge": "cli"
        }))
        sys.exit(1)

    # Read claim text from CLI argument or stdin
    claim_text = ""
    if len(sys.argv) > 1:
        claim_text = " ".join(sys.argv[1:])
    else:
        try:
            claim_text = sys.stdin.read()
        except Exception:
            claim_text = ""

    result = predictor.predict(claim_text, bridge_name="cli")
    print(json.dumps(result))

if __name__ == "__main__":
    main()

