#!/usr/bin/env bash
# 서버 코드를 받아 암호화한다. 고객 파일(uploads)은 받지 않고 .env는 항목 이름만 남긴다.
set -euo pipefail
out=$1; code=$(mktemp -d); trap 'rm -rf "$code"' EXIT
ftp() { lftp --env-password -u "$FTP_USER" "$FTP_URL" -e "set cmd:fail-exit yes; set net:max-retries 3; set net:timeout 30; $1; bye"; }

ftp "mirror --parallel=4 --no-perms -X uploads/ -X .env -X '.env.*' -X '*.log' -X '*.zip' -X '*.sql.gz' '$FTP_DIR' '$code/tattoo'" > /dev/null
{ ftp "cat '$FTP_DIR/.env'" 2>/dev/null || true; } | sed -nE 's/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=.*/\1/p' > "$code/env-names.txt"

mkdir -p "$out"
key=$(openssl rand -hex 32)
tar -C "$code" -cz . | KEY=$key openssl enc -aes-256-cbc -pbkdf2 -pass env:KEY -out "$out/snapshot.enc"
printf %s "$key" | openssl pkeyutl -encrypt -pubin -inkey "$(dirname "$0")/snapshot.pub" -pkeyopt rsa_padding_mode:oaep -out "$out/key.enc"
echo "받은 파일 $(find "$code/tattoo" -type f | wc -l)개"
