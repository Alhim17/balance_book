@echo off
setlocal

set "ROOT=%~dp0"
set "BE=%ROOT%BalanceBookBe"
set "FE=%ROOT%BalanceBookFe"

where php >nul 2>&1
if errorlevel 1 (
    echo PHP tidak ditemukan di PATH.
    exit /b 1
)

if not exist "%BE%\vendor\autoload.php" (
    echo Backend belum di-setup. Jalankan "composer setup" di BalanceBookBe terlebih dahulu.
    exit /b 1
)
if not exist "%BE%\.env" (
    echo File BalanceBookBe\.env belum ada. Jalankan "composer setup" di BalanceBookBe terlebih dahulu.
    exit /b 1
)

echo [1/4] Migrasi database backend...
pushd "%BE%"
php artisan migrate --force
set "ERR=%ERRORLEVEL%"
popd
if not "%ERR%"=="0" (
    echo Migrasi gagal. Pastikan database aktif dan BalanceBookBe\.env sudah sesuai.
    exit /b %ERR%
)

echo [2/4] Menyalakan backend ^& ADB reverse...
call "%FE%\start-dev.cmd"
if errorlevel 1 exit /b %ERRORLEVEL%

echo [3/4] Build ^& install aplikasi Android...
pushd "%FE%"
call "%FE%\gradlew.bat" installDebug
set "ERR=%ERRORLEVEL%"
popd
if not "%ERR%"=="0" exit /b %ERR%

echo [4/4] Membuka BalanceBook di perangkat...
set "ADB_DIR="
where adb >nul 2>&1
if not errorlevel 1 set "ADB_DIR=PATH"
if not defined ADB_DIR if exist "%LOCALAPPDATA%\Android\Sdk\platform-tools\adb.exe" set "ADB_DIR=%LOCALAPPDATA%\Android\Sdk\platform-tools"
if not defined ADB_DIR if defined ANDROID_HOME if exist "%ANDROID_HOME%\platform-tools\adb.exe" set "ADB_DIR=%ANDROID_HOME%\platform-tools"
if not defined ADB_DIR if defined ANDROID_SDK_ROOT if exist "%ANDROID_SDK_ROOT%\platform-tools\adb.exe" set "ADB_DIR=%ANDROID_SDK_ROOT%\platform-tools"

if defined ADB_DIR (
    if not "%ADB_DIR%"=="PATH" set "PATH=%ADB_DIR%;%PATH%"
    for /f "tokens=1,2" %%A in ('adb devices') do (
        if "%%B"=="device" adb -s %%A shell am start -n com.kelas.balancebook/.MainActivity >nul
    )
) else (
    echo APK terpasang, tetapi adb tidak ditemukan di PATH/SDK default untuk auto-launch.
)

echo.
echo Semua project berjalan:
echo   API   : http://localhost:8000/api/
echo   Admin : http://127.0.0.1:8000/admin
exit /b 0
