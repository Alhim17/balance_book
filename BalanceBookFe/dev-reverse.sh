#!/usr/bin/env bash
#
# dev-reverse.sh — jembatani HP fisik ke Laravel di mesin dev via USB.
#
# Menjalankan `adb reverse tcp:8000 tcp:8000` sehingga port 8000 di HP
# dialihkan ke port 8000 mesin dev (tempat `php artisan serve`). Dengan ini
# aplikasi debug (BASE_URL = http://localhost:8000/api/) bisa mengakses
# backend TANPA bergantung ke WiFi/LAN.
#
# Pemakaian:
#   ./dev-reverse.sh            # adb reverse port default 8000
#   ./dev-reverse.sh 8080       # pakai port lain (sesuaikan BASE_URL juga)
#   ./dev-reverse.sh --list     # tampilkan daftar reverse aktif
#   ./dev-reverse.sh --remove   # hapus reverse
#
set -euo pipefail

ADB="${ADB:-adb}"
PORT="${1:-8000}"

case "${1:-}" in
  --list)
    echo "Reverse aktif:"; "$ADB" reverse --list; exit 0 ;;
  --remove)
    echo "Menghapus reverse tcp:${PORT}..."; "$ADB" reverse --remove "tcp:${PORT}" || true; exit 0 ;;
  -h|--help)
    grep '^#' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
esac

if ! command -v "$ADB" >/dev/null 2>&1; then
  echo "[!] adb tidak ditemukan di PATH. Set ADB=/path/ke/adb lalu jalankan ulang." >&2
  exit 1
fi

# Pastikan ada tepat satu device terhubung.
DEVICES="$("$ADB" devices | awk 'NR>1 && $2=="device" {print $1}')"
COUNT="$(printf '%s\n' "$DEVICES" | grep -c . || true)"

if [ "$COUNT" -eq 0 ]; then
  echo "[!] Tidak ada device terdeteksi. Cek kabel USB & aktifkan USB debugging." >&2
  "$ADB" devices >&2
  exit 1
fi

if [ "$COUNT" -gt 1 ]; then
  echo "[i] Terdeteksi $COUNT device — reverse akan diterapkan ke semua device."
fi

for SERIAL in $DEVICES; do
  "$ADB" -s "$SERIAL" reverse "tcp:${PORT}" "tcp:${PORT}"
  echo "[ok] $SERIAL : tcp:${PORT} -> tcp:${PORT}"
done

echo
echo "Verifikasi dari HP (lewat adb shell):"
echo "  $ADB shell curl -s http://localhost:${PORT}/api/me"
echo
echo "Ingat: jalankan Laravel dengan"
echo "  php artisan serve --host=0.0.0.0 --port=${PORT}"
