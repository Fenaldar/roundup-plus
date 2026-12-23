@echo off
cd /d "%~dp0"
set PYTHONDONTWRITEBYTECODE=1
py -3.13 -B src\app.py
if errorlevel 1 pause
