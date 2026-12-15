
import os
import threading
import time
import psutil
from typing import List, Dict, Any, Optional

try:
    from llama_cpp import Llama
except ImportError:
    Llama = None

DEFAULT_MODEL_PATH = os.path.join(
    os.path.dirname(__file__),
    "models",
    "qwen2.5-1.5b-instruct-q4_k_m.gguf"
)


class TruthLensSlmPredictor:
    """
    CPU-based SLM inference engine for TruthLens.
    Runs Qwen 2.5 1.5B Instruct GGUF on CPU.
    """

    _instance = None
    _llm = None

    def __init__(
        self,
        model_path: str = DEFAULT_MODEL_PATH,
        n_threads: Optional[int] = None,
        n_ctx: int = 1024,
        n_batch: int = 512
    ):
        self.model_path = model_path
        phys_cores = psutil.cpu_count(logical=False) or 4
        logical_cores = psutil.cpu_count(logical=True) or phys_cores
        self.n_threads = n_threads if n_threads is not None else min(8, max(2, phys_cores))
        self.n_threads_batch = min(logical_cores, max(self.n_threads, logical_cores))
        self.n_ctx = n_ctx
        self.n_batch = n_batch
        self._inference_lock = threading.Lock()
        self.load_model()

    def load_model(self):
        if Llama is None:
            raise RuntimeError(
                "llama-cpp-python is not installed."
            )

        if not os.path.exists(self.model_path):
            raise FileNotFoundError(
                f"Model file not found at: {self.model_path}"
            )

        print(
            f"Loading Qwen model (CPU, {self.n_threads} decode threads / "
            f"{self.n_threads_batch} batch threads, n_ctx={self.n_ctx}, n_batch={self.n_batch})..."
        )

        start_time = time.time()

        self.llm = Llama(
            model_path=self.model_path,
            n_ctx=self.n_ctx,
            n_batch=self.n_batch,
            n_threads=self.n_threads,
            n_threads_batch=self.n_threads_batch,
            n_gpu_layers=0,
            use_mmap=True,
            verbose=False
        )

        # Brief 1-token warm-up so the first user query avoids cold-start overhead
        try:
            self.llm("<|im_start|>user\nhi<|im_end|>\n<|im_start|>assistant\n", max_tokens=1, temperature=0.0, echo=False)
        except Exception:
            pass

        elapsed = time.time() - start_time
        mem_mb = self.get_memory_usage_mb()

        print(
            f"Model loaded successfully in {elapsed:.2f}s! "
            f"Process RAM: {mem_mb:.1f} MB"
        )

    @staticmethod
    def get_memory_usage_mb() -> float:
        process = psutil.Process(os.getpid())
        return process.memory_info().rss / (1024 * 1024)

    def generate_chat_response(
        self,
        prompt: str,
        history: Optional[List[Dict[str, str]]] = None,
        system_prompt: Optional[str] = None,
        max_tokens: int = 150,
        temperature: float = 0.2,
        top_p: float = 0.8
    ) -> Dict[str, Any]:

        # Ultra-concise grounded instruction (minimal prefill tokens, strict anti-hallucination guard)
        if not system_prompt:
            system_prompt = (
                "You are TruthLens AI. Summarize objectively in 2-3 concise sentences using ONLY the provided context. "
                "Follow any Verified Verdict given in context without contradicting it, and never invent URLs, dates, or sources."
            )

        # Build bounded ChatML prompt (keep last 2 turns capped to keep CPU prefill fast)
        chatml_parts = [
            f"<|im_start|>system\n{system_prompt.strip()}<|im_end|>"
        ]

        if history:
            for turn in history[-2:]:
                if not isinstance(turn, dict):
                    continue
                role = (
                    "user"
                    if turn.get("role") in ["user", "human"]
                    else "assistant"
                )

                raw_text = (turn.get("text") or turn.get("content") or "").strip()
                if raw_text:
                    cap = 160 if role == "user" else 180
                    clipped = (raw_text[:cap] + "...") if len(raw_text) > cap else raw_text
                    chatml_parts.append(
                        f"<|im_start|>{role}\n{clipped}<|im_end|>"
                    )

        chatml_parts.append(
            f"<|im_start|>user\n{prompt.strip()}<|im_end|>\n"
            f"<|im_start|>assistant\n"
        )

        full_prompt = "\n".join(chatml_parts)

        mem_before = self.get_memory_usage_mb()
        start_time = time.time()

        with self._inference_lock:
            output = self.llm(
                full_prompt,
                max_tokens=max_tokens,
                temperature=temperature,
                top_p=top_p,
                top_k=1 if temperature == 0.0 else 20,
                repeat_penalty=1.08,
                stop=[
                    "<|im_end|>",
                    "<|endoftext|>",
                    "<|im_start|>"
                ],
                echo=False
            )

        elapsed = time.time() - start_time
        mem_after = self.get_memory_usage_mb()

        choice = output["choices"][0]
        reply_text = choice["text"].strip()

        usage = output.get("usage", {})

        completion_tokens = usage.get(
            "completion_tokens",
            len(reply_text.split())
        )

        prompt_tokens = usage.get(
            "prompt_tokens",
            len(full_prompt.split())
        )

        tokens_per_sec = completion_tokens / max(0.01, elapsed)

        return {
            "success": True,
            "reply": reply_text,
            "metrics": {
                "response_time_sec": round(elapsed, 3),
                "completion_tokens": completion_tokens,
                "prompt_tokens": prompt_tokens,
                "tokens_per_second": round(tokens_per_sec, 2),
                "process_ram_mb": round(mem_after, 1),
                "ram_delta_mb": round(mem_after - mem_before, 2)
            },
            "model": "Qwen2.5-1.5B-Instruct-GGUF-Q4_K_M",
            "provider": "local_slm_cpu"
        }
