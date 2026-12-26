#!/bin/sh
# Runs at every start of the Railway container, before FrankenPHP:
# persistent folders, JWT keys, database migrations, administrator account, demo data.
set -e
cd /app

fail() { echo "ERREUR : $1" >&2; exit 1; }
[ -n "$APP_SECRET" ] || fail "variable APP_SECRET manquante"
[ -n "$DATABASE_URL" ] || fail "variable DATABASE_URL manquante"
[ -n "$JWT_PASSPHRASE" ] || fail "variable JWT_PASSPHRASE manquante"
[ ${#MERCURE_JWT_SECRET} -ge 32 ] || fail "MERCURE_JWT_SECRET doit faire au moins 32 caractères"
[ -n "$FRONTEND_URL" ] || fail "variable FRONTEND_URL manquante (ex. https://studyconnect.up.railway.app)"

# Without a mail provider, "mot de passe oublié" answers normally but no email ever leaves.
case "$MAILER_DSN" in
  ""|null://*) echo "ATTENTION : MAILER_DSN non configuré, les emails de réinitialisation ne partent pas (voir README, Emails réels)." >&2 ;;
  smtp://*|smtps://*|*+smtp://*) echo "Emails par SMTP : bloqué par Railway sauf offre Pro. Sinon, utilisez cloudflare+api://… ou brevo+api://…" >&2 ;;
esac
[ -n "$MAILER_FROM" ] || echo "ATTENTION : MAILER_FROM manquant (adresse d'expéditeur validée chez le fournisseur)." >&2

# --- Persistent data (Railway volume mounted at $DATA_DIR) ---
DATA="${DATA_DIR:-/data}"
mkdir -p "$DATA/uploads/photos" "$DATA/ressources" "$DATA/jwt"
rm -rf public/uploads storage/ressources
ln -sfn "$DATA/uploads" public/uploads
ln -sfn "$DATA/ressources" storage/ressources

# --- JWT keys: generated once, kept in the volume (existing sessions survive redeploys) ---
export JWT_SECRET_KEY="$DATA/jwt/private.pem"
export JWT_PUBLIC_KEY="$DATA/jwt/public.pem"

# --- Mercure: Symfony publishes to the hub in this same container; browsers use the public address ---
export MERCURE_URL="${MERCURE_URL:-http://127.0.0.1:${PORT:-8080}/.well-known/mercure}"
export MERCURE_PUBLIC_URL="${MERCURE_PUBLIC_URL:-${FRONTEND_URL%/}/.well-known/mercure}"
export MERCURE_DB_PATH="${MERCURE_DB_PATH:-$DATA/mercure.db}"

php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction
# JWT_PASSPHRASE changed since the keys were made → new keys (students simply log in again).
if ! php -r 'exit(openssl_pkey_get_private(file_get_contents(getenv("JWT_SECRET_KEY")), getenv("JWT_PASSPHRASE")) ? 0 : 1);'; then
  echo "Clés JWT illisibles avec JWT_PASSPHRASE : nouvelles clés générées."
  php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction
fi
php bin/console cache:clear --no-interaction

# --- Database (Railway MySQL may still be starting) ---
i=0
until php bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
  i=$((i + 1))
  [ $i -ge 30 ] && fail "base de données injoignable (vérifiez DATABASE_URL)"
  echo "En attente de la base de données…"
  sleep 2
done
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# --- Administrator (from Railway variables, never from Git) ---
if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
  php bin/console app:admin:create "$ADMIN_EMAIL" --password="$ADMIN_PASSWORD" --no-interaction \
    || echo "ATTENTION : administrateur non mis à jour (ADMIN_PASSWORD : 12 caractères minimum, une majuscule, un chiffre et un symbole)." >&2
fi

# --- Demo data (optional, safe to run again: never duplicates) ---
if [ "$LOAD_DEMO_DATA" = "1" ]; then
  php bin/console app:demo-data --no-interaction
fi

exec "$@"
