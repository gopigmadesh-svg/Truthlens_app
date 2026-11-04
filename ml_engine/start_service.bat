@echo off
echo =====================================================================
echo Starting TruthLens Local ML Microservice (Flask on 127.0.0.1:5000)
echo =====================================================================
cd /d "%~dp0"
"venv\Scripts\python.exe" app.py
pause

