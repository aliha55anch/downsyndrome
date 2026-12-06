@echo off
rem Starts the site with XAMPP PHP 8.3 (the PHP on PATH is 8.6, which this project cannot use).
set "PATH=C:\xampp\php;%PATH%"
cd /d "%~dp0"
php -v | findstr /b PHP
php artisan serve %*
