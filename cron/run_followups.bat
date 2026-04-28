@echo off
:: =============================================================
:: PlotSuite — Follow-up Processor Task
:: 
:: HOW TO SET UP (run once):
::   1. Open Task Scheduler (search in Start Menu)
::   2. Click "Create Basic Task"
::   3. Name: "PlotSuite Follow-up Processor"
::   4. Trigger: Daily, then edit to repeat every 15 minutes
::   5. Action: Start a program
::   6. Program: C:\xampp\htdocs\plotsuite\cron\run_followups.bat
::   7. Finish
::
:: OR run this file manually at any time to fire pending follow-ups
:: =============================================================

"C:\xampp\php\php.exe" "C:\xampp\htdocs\plotsuite\cron\process_followups.php" >> "C:\xampp\htdocs\plotsuite\cron\followup.log" 2>&1
