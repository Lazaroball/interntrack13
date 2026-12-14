# Run from the project folder:  powershell -ExecutionPolicy Bypass -File .\delete-old-files.ps1
Remove-Item -Force -ErrorAction SilentlyContinue app\Http\Controllers\LateEnrolleeController.php
Remove-Item -Recurse -Force -ErrorAction SilentlyContinue resources\views\late-enrollees
Write-Host "Done."
