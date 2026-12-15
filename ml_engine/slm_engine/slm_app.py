import os
import psutil
from flask import Flask, request, jsonify
from flask_cors import CORS
from slm_predictor import TruthLensSlmPredictor
from verifier import verify_claim_with_slm

app = Flask(__name__)
CORS(app)

# Initialize predictor globally once on startup
predictor = None

def get_predictor():
    global predictor
    if predictor is None:
        predictor = TruthLensSlmPredictor()
    return predictor

@app.route("/health", methods=["GET"])
def health_check():
    """Health check endpoint providing runtime and memory telemetry."""
    process = psutil.Process(os.getpid())
    ram_mb = process.memory_info().rss / (1024 * 1024)
    model_loaded = predictor is not None

    return jsonify({
        "status": "healthy",
        "service": "TruthLens Experimental SLM Microservice",
        "model": "Qwen 2.5 1.5B Instruct GGUF (Q4_K_M)",
        "model_loaded": model_loaded,
        "inference_device": "CPU (Intel AVX2)",
        "cpu_logical_cores": psutil.cpu_count(logical=True),
        "cpu_physical_cores": psutil.cpu_count(logical=False),
        "service_ram_mb": round(ram_mb, 1),
        "port": 5001
    }), 200

@app.route("/chat", methods=["POST"])
def chat():
    """
    Experimental chat endpoint for TruthLens local AI model.
    Receives prompt, optional history, and parameters, returning conversational output with performance metrics.
    """
    data = request.get_json(silent=True)
    if not data or not isinstance(data, dict):
        return jsonify({"success": False, "error": "Invalid JSON body"}), 400

    prompt = (data.get("prompt") or data.get("message") or "").strip()
    if not prompt:
        return jsonify({"success": False, "error": "Prompt cannot be empty"}), 400

    history = data.get("history", [])
    if not isinstance(history, list):
        return jsonify({"success": False, "error": "history must be a list"}), 400
    system_prompt = data.get("system_prompt")
    try:
        max_tokens = int(data.get("max_tokens", 150))
        temperature = float(data.get("temperature", 0.2))
    except (TypeError, ValueError):
        return jsonify({"success": False, "error": "Invalid max_tokens or temperature value"}), 400

    max_tokens = max(32, min(512, max_tokens))
    temperature = max(0.0, min(1.5, temperature))

    try:
        engine = get_predictor()
        result = engine.generate_chat_response(
            prompt=prompt,
            history=history,
            system_prompt=system_prompt,
            max_tokens=max_tokens,
            temperature=temperature
        )
        return jsonify(result), 200
    except Exception as e:
        return jsonify({"success": False, "error": str(e)}), 500


@app.route("/verify", methods=["POST"])
def verify():
    """
    Structured evidence-grounded factual verification endpoint using Qwen 2.5 1.5B.
    Performs Subject-Action-Object-Qualifier-Date decomposition, authority-tier ranking,
    entity-relation contradiction checking, and evidence-calibrated Trust Score computation.
    """
    data = request.get_json(silent=True)
    if not data or not isinstance(data, dict):
        return jsonify({"success": False, "error": "Invalid JSON body"}), 400

    claim = (data.get("claim") or data.get("text") or data.get("content") or "").strip()
    if not claim:
        return jsonify({"success": False, "error": "Claim cannot be empty"}), 400

    sources = data.get("sources", [])
    if not isinstance(sources, list):
        return jsonify({"success": False, "error": "sources must be a list"}), 400

    allow_knowledge_fallback = bool(data.get("allow_knowledge_fallback", False))

    try:
        engine = get_predictor()
        result = verify_claim_with_slm(
            engine,
            claim=claim,
            sources=sources,
            allow_knowledge_fallback=allow_knowledge_fallback,
        )
        return jsonify(result), 200
    except Exception as e:
        return jsonify({"success": False, "error": str(e)}), 500

if __name__ == "__main__":
    print("=" * 65)
    print("  TruthLens Experimental SLM Microservice (Phase 6.1)")
    print("  Model: Qwen 2.5 1.5B Instruct GGUF Q4_K_M (CPU AVX2)")
    print("  Port: 5001 (Isolated from existing ML port 5000)")
    print("=" * 65)
    
    # Pre-load model on startup
    get_predictor()
    
    # Run on port 5001 (threaded=True; predictor uses an internal inference lock)
    app.run(host="127.0.0.1", port=5001, debug=False, threaded=True)

