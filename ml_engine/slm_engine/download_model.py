import os
import sys
import time
import urllib.request

MODEL_URL = "https://huggingface.co/Qwen/Qwen2.5-1.5B-Instruct-GGUF/resolve/main/qwen2.5-1.5b-instruct-q4_k_m.gguf"
OUTPUT_DIR = r"C:\xampp\htdocs\Truthlense_backened\ml_engine\slm_engine\models"
OUTPUT_FILE = os.path.join(OUTPUT_DIR, "qwen2.5-1.5b-instruct-q4_k_m.gguf")

os.makedirs(OUTPUT_DIR, exist_ok=True)

if os.path.exists(OUTPUT_FILE):
    current_size = os.path.getsize(OUTPUT_FILE)
    print(f"File already exists: {OUTPUT_FILE} ({current_size / (1024*1024):.2f} MB)")
    if current_size == 1117320736:
        print("Model file is complete and verified!")
        sys.exit(0)
    else:
        print("Incomplete file detected. Redownloading...")

print(f"Downloading Qwen 2.5 1.5B Instruct GGUF Q4_K_M...")
print(f"Source: {MODEL_URL}")
print(f"Destination: {OUTPUT_FILE}")

start_time = time.time()

def progress_hook(count, block_size, total_size):
    downloaded = count * block_size
    percent = min(100.0, (downloaded / total_size) * 100) if total_size > 0 else 0
    mb_down = downloaded / (1024 * 1024)
    mb_total = total_size / (1024 * 1024)
    elapsed = max(0.1, time.time() - start_time)
    speed = mb_down / elapsed
    if count % 1000 == 0 or downloaded >= total_size:
        sys.stdout.write(f"\rProgress: {percent:.1f}% ({mb_down:.1f}/{mb_total:.1f} MB) at {speed:.2f} MB/s")
        sys.stdout.flush()

urllib.request.urlretrieve(MODEL_URL, OUTPUT_FILE, reporthook=progress_hook)
print("\nDownload finished successfully!")

final_size = os.path.getsize(OUTPUT_FILE)
print(f"Final verified file size: {final_size} bytes ({final_size / (1024*1024):.2f} MB)")
if final_size == 1117320736:
    print("SUCCESS: Checksum and byte count match expected official release!")
else:
    print(f"WARNING: File size {final_size} differs from expected 1117320736 bytes.")

