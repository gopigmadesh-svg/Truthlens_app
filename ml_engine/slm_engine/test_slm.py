import os
import sys
import time
import json
import psutil

sys.path.insert(0, os.path.dirname(__file__))
from slm_predictor import TruthLensSlmPredictor

def run_phase_6_1_evaluation():
    print("=" * 70)
    print("  TRUTHLENS PHASE 6.1 – LOCAL SLM BENCHMARK & EVALUATION")
    print("=" * 70)

    # 1. Base System Telemetry
    vm = psutil.virtual_memory()
    initial_system_ram_mb = (vm.total - vm.available) / (1024 * 1024)
    total_system_ram_mb = vm.total / (1024 * 1024)
    print(f"\n[System Status Before Loading Model]")
    print(f"Total System RAM: {total_system_ram_mb:.1f} MB ({total_system_ram_mb/1024:.2f} GB)")
    print(f"Currently Used System RAM: {initial_system_ram_mb:.1f} MB")
    print(f"Available System RAM: {vm.available / (1024 * 1024):.1f} MB")

    process = psutil.Process(os.getpid())
    proc_ram_initial = process.memory_info().rss / (1024 * 1024)
    print(f"Python Process Initial RAM: {proc_ram_initial:.1f} MB")

    # 2. Model Loading
    print(f"\n[Loading Model: Qwen 2.5 1.5B Instruct GGUF Q4_K_M (CPU AVX2)]")
    t0 = time.time()
    engine = TruthLensSlmPredictor(n_threads=6, n_ctx=2048)
    load_time = time.time() - t0

    proc_ram_loaded = process.memory_info().rss / (1024 * 1024)
    model_ram_delta = proc_ram_loaded - proc_ram_initial
    print(f"Model Load Time: {load_time:.2f} seconds")
    print(f"Process RAM After Loading: {proc_ram_loaded:.1f} MB")
    print(f"Model Memory Footprint in RAM: {model_ram_delta:.1f} MB ({model_ram_delta/1024:.2f} GB)")

    # 3. Test Prompts
    test_prompts = [
        {
            "id": "test_1_greeting",
            "name": "Conversational Greeting",
            "prompt": "Hello! What can you do as an AI assistant?",
            "max_tokens": 128
        },
        {
            "id": "test_2_concept",
            "name": "Conceptual Definition",
            "prompt": "What is misinformation and why is fact-checking important?",
            "max_tokens": 200
        },
        {
            "id": "test_3_fact_check",
            "name": "Fact-Checking Knowledge Query",
            "prompt": "Is it true that humans have landed on the Moon?",
            "max_tokens": 150
        }
    ]

    results = []

    for item in test_prompts:
        print(f"\n" + "-" * 70)
        print(f"Running: {item['name']}")
        print(f"Prompt: \"{item['prompt']}\"")
        print("-" * 70)

        res = engine.generate_chat_response(
            prompt=item["prompt"],
            max_tokens=item["max_tokens"],
            temperature=0.7
        )

        metrics = res["metrics"]
        print(f"Response:\n{res['reply']}")
        print(f"\nMetrics:")
        print(f"  • Latency: {metrics['response_time_sec']} seconds")
        print(f"  • Tokens Generated: {metrics['completion_tokens']}")
        print(f"  • Generation Speed: {metrics['tokens_per_second']} tokens/sec")
        print(f"  • Process RAM: {metrics['process_ram_mb']} MB")

        results.append({
            "test_id": item["id"],
            "name": item["name"],
            "prompt": item["prompt"],
            "reply": res["reply"],
            "metrics": metrics
        })

    # Summary Report
    avg_speed = sum(r["metrics"]["tokens_per_second"] for r in results) / len(results)
    avg_latency = sum(r["metrics"]["response_time_sec"] for r in results) / len(results)
    final_proc_ram = process.memory_info().rss / (1024 * 1024)

    summary = {
        "model": "Qwen 2.5 1.5B Instruct GGUF Q4_K_M",
        "device": "CPU (Intel i5-11400F, 6 threads, AVX2)",
        "cuda_required": False,
        "model_file_size_mb": os.path.getsize(engine.model_path) / (1024 * 1024),
        "model_ram_footprint_mb": round(model_ram_delta, 1),
        "peak_process_ram_mb": round(final_proc_ram, 1),
        "average_tokens_per_second": round(avg_speed, 2),
        "average_response_time_sec": round(avg_latency, 2),
        "tests": results
    }

    report_path = os.path.join(os.path.dirname(__file__), "phase_6_1_test_results.json")
    with open(report_path, "w", encoding="utf-8") as f:
        json.dump(summary, f, indent=4)

    print("\n" + "=" * 70)
    print(f"  PHASE 6.1 BENCHMARK COMPLETE!")
    print(f"  Average Speed: {avg_speed:.2f} tokens/sec")
    print(f"  Model RAM Usage: {model_ram_delta:.1f} MB (~{model_ram_delta/1024:.2f} GB)")
    print(f"  Results saved to: {report_path}")
    print("=" * 70)

if __name__ == "__main__":
    run_phase_6_1_evaluation()

