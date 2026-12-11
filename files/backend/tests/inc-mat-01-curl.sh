#!/usr/bin/env bash
# INC-MAT-01 — reproduction rejouable avec curl, sur une base de test (jamais la production).
#
#   composer db:rebuild -- --database=bts_inc --yes
#   DB_NAME=bts_inc php -d variables_order=EGPCS -S 127.0.0.1:8080 -t public public/router.php   # autre terminal
# (sans -d variables_order=EGPCS, le serveur intégré ignore DB_NAME et lit la base du .env)
# Les valeurs envoyées restent en ASCII : sous Git Bash (Windows), les accents passés à curl sont mal encodés.
#   DB_NAME=bts_inc bash tests/inc-mat-01-curl.sh
#
# Comptes fictifs du jeu d'essai (02_seed.sql). Les cookies de session sont gardés dans un
# dossier temporaire supprimé à la fin ; ils ne sont jamais affichés.
set -u
cd "$(dirname "$0")/.."
BASE=${BASE:-http://127.0.0.1:8080}
MDP=repairlab2026
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

# État de l'incident en base (statut + historique), lu directement en SQL.
etat() {
    php -r '
        require "vendor/autoload.php";
        Dotenv\Dotenv::createImmutable(".")->safeLoad();
        $s = require "config/settings.php";
        $d = App\Database\DatabaseFactory::create($s["database"]);
        $id = (int) $argv[1];
        $i = $d->get("INCIDENT", ["statut", "est_bloquant"], ["id_incident" => $id]);
        echo "   SQL INCIDENT $id : statut=", $i["statut"] ?? "?", ", est_bloquant=", $i["est_bloquant"] ?? "?", PHP_EOL;
        foreach ($d->select("HISTORIQUE_INCIDENT", ["ancien_etat", "nouvel_etat", "id_utilisateur", "motif"], ["id_incident" => $id, "ORDER" => "id_historique"]) as $h) {
            echo "   SQL HISTORIQUE : ", $h["ancien_etat"] ?? "NULL", " -> ", $h["nouvel_etat"], " (utilisateur ", $h["id_utilisateur"], ", motif ", $h["motif"] ?? "NULL", ")", PHP_EOL;
        }
    ' "$1"
}

# Premier jeton CSRF d'une page HTML (le champ peut tenir sur deux lignes).
extraire() { tr '\n' ' ' | grep -o 'name="csrf"[^>]*value="[^"]*"' | head -1 | sed 's/.*value="\([^"]*\)"/\1/'; }

# connexion <fichier cookies> <email> : récupère le jeton CSRF de /login puis se connecte.
connexion() {
    local jar=$1 email=$2 csrf
    csrf=$(curl -s -c "$jar" -b "$jar" "$BASE/login" | extraire)
    curl -s -o /dev/null -w "   POST /login ($email) -> %{http_code} %{redirect_url}\n" -c "$jar" -b "$jar" \
        --data-urlencode "email=$email" --data-urlencode "password=$MDP" --data-urlencode "csrf=$csrf" "$BASE/login"
}

# jeton CSRF de la page d'un incident (formulaires de cette page).
jeton() { curl -s -b "$1" "$BASE/incidents/$2" | extraire; }

# Requête affichée : statut, en-tête Location, corps (abrégé, balises HTML retirées).
montre() {
    local h=$TMP/entetes.txt b=$TMP/corps.txt
    curl -s -D "$h" -o "$b" "$@"
    head -1 "$h" | tr -d '\r' | sed 's/^/   /'
    grep -i '^location:' "$h" | tr -d '\r' | sed 's/^/   /'
    tr '\r\n' '  ' < "$b" | sed 's/<style[^<]*<\/style>//g; s/<[^>]*>/ /g; s/  */ /g' | cut -c1-230 | sed 's/^/   corps : /'
    echo
}

ADH=$TMP/adherent.txt; TEC=$TMP/technicien.txt
echo "== $(date '+%Y-%m-%d %H:%M:%S') — base ${DB_NAME:-(.env)}, serveur $BASE"

echo; echo "T00 Préparation : l'adhérente Camille signale un incident sur la découpeuse laser (équipement 3) par le formulaire"
connexion "$ADH" camille.durand@fabrique.example
CSRF=$(curl -s -b "$ADH" "$BASE/equipements/3" | extraire)
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$ADH" -c "$ADH" --data-urlencode equipmentId=3 \
    --data-urlencode "titre=Decoupeuse laser : le laser ne s allume plus" --data-urlencode "description=Signalement fictif pour INC-MAT-01." \
    --data-urlencode nature=TECHNIQUE --data-urlencode "csrf=$CSRF" "$BASE/incidents")
ID=${LOC##*/}
echo "   POST /incidents -> redirection vers $LOC (incident $ID)"
# Garde-fou : le serveur et ce script doivent viser la même base, sinon on arrête tout.
if ! php -r 'require "vendor/autoload.php"; Dotenv\Dotenv::createImmutable(".")->safeLoad(); $s = require "config/settings.php";
        exit(App\Database\DatabaseFactory::create($s["database"])->has("INCIDENT", ["id_incident" => (int) $argv[1]]) ? 0 : 1);' "${ID:-0}"; then
    echo "ARRÊT : l'incident $ID est absent de la base ${DB_NAME:-(.env)} : le serveur utilise une autre base."
    exit 1
fi
etat "$ID"

echo; echo "T01 Adhérente : clôture directe par le formulaire HTML (jeton CSRF valide)"
montre -b "$ADH" --data-urlencode nouvelEtat=CLOTURE --data-urlencode "csrf=$(jeton "$ADH" "$ID")" "$BASE/incidents/$ID/transition"
etat "$ID"

echo "T02 Adhérente : clôture directe par l'API JSON"
montre -b "$ADH" -H 'Content-Type: application/json' -d '{"nouvelEtat":"CLOTURE"}' "$BASE/api/incidents/$ID/transition"
etat "$ID"

echo "T03 Adhérente : rendre l'incident bloquant par l'API (R3)"
montre -b "$ADH" -H 'Content-Type: application/json' -d '{"bloquant":true}' "$BASE/api/incidents/$ID/bloquant"

echo "T04 Technicien Karim : saut OUVERT -> CLOTURE par le formulaire HTML"
connexion "$TEC" karim.benali@fabrique.example
montre -b "$TEC" -c "$TEC" --data-urlencode nouvelEtat=CLOTURE --data-urlencode "csrf=$(jeton "$TEC" "$ID")" "$BASE/incidents/$ID/transition"
etat "$ID"

echo "T05 Technicien : saut OUVERT -> CLOTURE par l'API"
montre -b "$TEC" -H 'Content-Type: application/json' -d '{"nouvelEtat":"CLOTURE"}' "$BASE/api/incidents/$ID/transition"
echo "T06 Technicien : saut OUVERT -> RESOLU par l'API"
montre -b "$TEC" -H 'Content-Type: application/json' -d '{"nouvelEtat":"RESOLU"}' "$BASE/api/incidents/$ID/transition"
etat "$ID"

echo "T07 R3 : le technicien qualifie l'incident bloquant, l'adhérente tente de réserver la découpeuse"
montre -b "$TEC" -H 'Content-Type: application/json' -d '{"bloquant":true}' "$BASE/api/incidents/$ID/bloquant"
J=$(date -d '+20 day' '+%Y-%m-%d' 2>/dev/null || php -r 'echo date("Y-m-d", strtotime("+20 day"));')
montre -b "$ADH" -H 'Content-Type: application/json' -d "{\"equipmentId\":3,\"debut\":\"$J 10:00:00\",\"fin\":\"$J 11:00:00\"}" "$BASE/api/reservations"
curl -s "$BASE/api/equipment/3" | php -r '$e = json_decode(stream_get_contents(STDIN), true); echo "   GET /api/equipment/3 : a_panne_bloquante=", var_export($e["a_panne_bloquante"] ?? $e["has_blocking_incident"] ?? null, true), PHP_EOL;'

echo; echo "T08 Parcours légitime du technicien : OUVERT -> EN_COURS -> RESOLU -> CLOTURE (API)"
for s in EN_COURS RESOLU CLOTURE; do
    montre -b "$TEC" -H 'Content-Type: application/json' -d "{\"nouvelEtat\":\"$s\"}" "$BASE/api/incidents/$ID/transition"
done
etat "$ID"

echo "T09 Après résolution : la réservation de la découpeuse redevient possible (R3)"
montre -b "$ADH" -H 'Content-Type: application/json' -d "{\"equipmentId\":3,\"debut\":\"$J 10:00:00\",\"fin\":\"$J 11:00:00\"}" "$BASE/api/reservations"

echo "T10 Retour arrière CLOTURE -> OUVERT sans motif, puis avec motif"
montre -b "$TEC" -H 'Content-Type: application/json' -d '{"nouvelEtat":"OUVERT"}' "$BASE/api/incidents/$ID/transition"
montre -b "$TEC" -H 'Content-Type: application/json' -d '{"nouvelEtat":"OUVERT","motif":"Controle INC-MAT-01"}' "$BASE/api/incidents/$ID/transition"
etat "$ID"
