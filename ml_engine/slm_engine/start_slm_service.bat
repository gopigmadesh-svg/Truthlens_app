@echo off
title TruthLens Experimental SLM Microservice (Port 5001)

echo =====================================================================
echo       TruthLens Experimental Local AI Service (Phase 6.1)
echo       Model: Qwen 2.5 1.5B Instruct GGUF Q4_K_M (CPU AVX2)
echo       Port: 5001
echo =====================================================================
echo.

set "PYTHON_EXE=%~dp0venv\Scripts\python.exe"

if not exist "%PYTHON_EXE%" (
    echo [ERROR] Virtual environment python.exe not found at:
    echo "%PYTHON_EXE%"
    pause
    exit /b 1
)

echo Starting SLM service on http://127.0.0.1:5001 ...
"%PYTHON_EXE%" "%~dp0slm_app.py"

pause

