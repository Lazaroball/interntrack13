@echo off
REM Run from C:\laragon\www\interntrack12 : removes the unused Laravel default files
del /Q "app\View\Components\AppLayout.php"
del /Q "app\View\Components\GuestLayout.php"
del /Q "resources\views\components\application-logo.blade.php"
del /Q "resources\views\components\auth-session-status.blade.php"
del /Q "resources\views\components\danger-button.blade.php"
del /Q "resources\views\components\dropdown-link.blade.php"
del /Q "resources\views\components\dropdown.blade.php"
del /Q "resources\views\components\input-error.blade.php"
del /Q "resources\views\components\input-label.blade.php"
del /Q "resources\views\components\modal.blade.php"
del /Q "resources\views\components\nav-link.blade.php"
del /Q "resources\views\components\primary-button.blade.php"
del /Q "resources\views\components\responsive-nav-link.blade.php"
del /Q "resources\views\components\secondary-button.blade.php"
del /Q "resources\views\components\text-input.blade.php"
del /Q "resources\views\dashboard.blade.php"
del /Q "resources\views\layouts\app.blade.php"
del /Q "resources\views\layouts\guest.blade.php"
del /Q "resources\views\layouts\navigation.blade.php"
del /Q "resources\views\profile\partials\delete-user-form.blade.php"
del /Q "resources\views\profile\partials\update-password-form.blade.php"
del /Q "resources\views\profile\partials\update-profile-information-form.blade.php"
del /Q "resources\views\welcome.blade.php"
rmdir "resources\views\layouts" 2>nul
rmdir "resources\views\profile\partials" 2>nul
echo Done.
