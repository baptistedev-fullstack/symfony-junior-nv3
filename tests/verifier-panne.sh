#!/usr/bin/env bash
# Usage : bash tests/verifier-panne.sh <adresse du site> <adresse de Mailpit>
#
# Prouve, sur le vrai site, qu'aucun email n'est perdu quand le serveur d'email ou le worker s'arrête :
#   1. serveur d'email arrêté : la réservation répond en moins de 2 secondes ;
#   2. l'envoi échoue, et le message reste en base ;
#   3. serveur redémarré : l'email arrive sans aucune commande, en moins de 2 minutes ;
#   4. worker arrêté, puis redémarré : l'email arrive aussi.
#
# ATTENTION : il arrête puis redémarre les services mailer et worker de ce projet. Mailpit garde ses emails en
# mémoire : ceux déjà reçus sont perdus. Les deux services sont remis en marche même après un échec ou Ctrl+C.
#
# Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue. Chaque attente est bornée.
# Il supprime à la fin les rendez-vous, les messages et les emails qu'il a créés (« controle-panne-... »).
# Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors).
set -u

usage='Usage : bash tests/verifier-panne.sh http://localhost:8080 http://localhost:8026'
site="${1:?$usage}"
site="${site%/}"
mailpit="${2:?$usage}"
mailpit="${mailpit%/}"

# docker compose lit le compose.yaml du projet, d'où que le script soit lancé.
cd "$(dirname "$0")/.." || exit 1

prefixe='controle-panne-'
marque="$prefixe$(date +%s)-$$"

# « oui » dès que le script a pu arrêter un service : avant, il n'a rien à redémarrer.
services_touches=non

dossier="$(mktemp -d)" || { echo "ÉCHEC : mktemp a échoué." >&2; exit 1; }

echec() {
  echo "ÉCHEC : $1" >&2
  shift
  for ligne in "$@"; do
    echo "  $ligne" >&2
  done
  exit 1
}

# « < /dev/null » : sans lui, docker compose exec lirait l'entrée du script.
sql() {
  docker compose exec -T database psql -U "${POSTGRES_USER:-app}" -d "${POSTGRES_DB:-app}" -v ON_ERROR_STOP=1 -qtA -c "$1" < /dev/null
}

# Remet les services en marche, puis supprime les données du contrôle.
# Le code de sortie reste celui du script, sauf si cette remise en état échoue après un succès.
nettoyer() {
  code=$?
  # Un second Ctrl+C n'interrompt pas la remise en marche.
  trap '' INT TERM HUP
  trap - EXIT
  if [ "$services_touches" = oui ]; then
    docker compose start mailer worker > "$dossier/relance" 2>&1 < /dev/null \
      || { cat "$dossier/relance" >&2; echo "ÉCHEC : relancez les services : docker compose start mailer worker" >&2; [ "$code" -ne 0 ] || code=1; }
  fi
  # Les messages d'abord : ils ne contiennent que l'identifiant du rendez-vous.
  sql "DELETE FROM messenger_messages m USING appointment a
         WHERE a.email LIKE '$prefixe%' AND strpos(m.body, 'appointmentId\\\";i:' || a.id || ';') > 0;
       DELETE FROM appointment WHERE email LIKE '$prefixe%'" \
    && curl --silent --show-error --fail --retry 10 --retry-delay 1 --retry-all-errors --max-time 10 -o /dev/null --request DELETE "$mailpit/api/v1/search?query=to:$prefixe" \
    || { echo "ÉCHEC : nettoyage incomplet, il reste des données « $prefixe... »." >&2; [ "$code" -ne 0 ] || code=1; }
  rm -rf "$dossier"
  exit "$code"
}
trap nettoyer EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

for service in app worker mailer database; do
  docker compose ps --status running --services < /dev/null | grep -qx "$service" \
    || echec "le service $service ne tourne pas." "Démarrez-le avant ce contrôle : docker compose up -d --wait $service"
done

# Le site et Mailpit doivent répondre avant le premier contrôle.
for adresse in "$site/" "$mailpit/api/v1/info"; do
  curl --silent --show-error --retry 10 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$adresse" \
    || echec "$adresse ne répond pas."
done

# Vide le compteur des réservations (20 par heure et par adresse), pour pouvoir relancer le script dans la même heure.
docker compose exec -T app php bin/console cache:pool:clear cache.rate_limiter > "$dossier/compteur" 2>&1 < /dev/null \
  || echec "le compteur des réservations n'a pas pu être vidé." "$(cat "$dossier/compteur")"

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

# reserver <créneau> <adresse email> -> écrit l'identifiant du rendez-vous dans $rendez_vous
# Jeton fixe et en-tête Origin : c'est la protection CSRF sans état de Symfony.
reserver() {
  reponse="$(curl --silent --show-error --max-time 30 -o /dev/null -w '%{http_code} %{time_total}' \
    --request POST --header "Origin: $site" \
    --data-raw 'booking[name]=Contrôle' --data-raw "booking[email]=$2" --data-raw 'booking[_token]=csrf-token' \
    "$site/reserver/$1")" || echec "réservation : curl a échoué (code $?)."
  verifier "réservation" 303 "${reponse%% *}"
  duree="${reponse##* }"
  # La partie entière suffit, et évite la virgule ou le point décimal selon la langue de la machine.
  [ "${duree%%[.,]*}" -lt 2 ] || echec "durée de la réservation" "attendu : moins de 2 secondes" "reçu    : $duree secondes"
  echo "OK : réponse en $duree seconde"
  rendez_vous="$(sql "SELECT id FROM appointment WHERE email = '$2'")" || echec "la base n'a pas répondu."
  [ -n "$rendez_vous" ] || echec "rendez-vous en base" "attendu : un identifiant" "reçu    : aucun"
}

# Nombre de confirmations de ce rendez-vous dans la file async (elle s'appelle « default » dans la table).
# Le rappel, prévu 24 heures avant le rendez-vous, y est aussi : on ne le compte pas.
confirmations_en_file() {
  sql "SELECT count(*) FROM messenger_messages
         WHERE queue_name = 'default' AND strpos(body, 'SendConfirmation') > 0
           AND strpos(body, 'appointmentId\\\";i:$rendez_vous;') > 0"
}

# Écrit dans $emails le nombre d'emails reçus par une adresse. Échoue si Mailpit ne répond pas : ce n'est pas « 0 email ».
compter_emails() {
  emails="$(curl --silent --show-error --fail --max-time 10 "$mailpit/api/v1/search?query=to:$1")" \
    || echec "Mailpit ne répond pas sur $mailpit (code $? de curl)." "Voir : docker compose ps mailer"
  emails="$(echo "$emails" | sed -n 's/.*"messages_count":\([0-9]*\).*/\1/p')"
  [ -n "$emails" ] || echec "réponse de Mailpit illisible" "attendu : un nombre d'emails (messages_count)" "reçu    : aucun"
}

# attendre_email <adresse> <secondes au plus> : un seul email, et plus rien dans la file.
# Le temps se compte depuis $debut, l'heure du redémarrage.
attendre_email() {
  while compter_emails "$1"; [ "$emails" = 0 ]; do
    [ $(($(date +%s) - debut)) -lt "$2" ] \
      || echec "email pour $1" "attendu : reçu en moins de $2 secondes" "reçu    : aucun" \
        "Voir : docker compose logs worker"
    sleep 1
  done
  echo "OK : email reçu en $(($(date +%s) - debut)) s, sans aucune commande"
  # Le worker retire le message juste après l'envoi.
  sleep 2
  compter_emails "$1"
  verifier "emails reçus" 1 "$emails"
  verifier "confirmations encore en file" 0 "$(confirmations_en_file)"
}

# Écrit les lignes du journal du worker.
journal_worker() {
  docker compose logs --no-color --no-log-prefix worker < /dev/null
}

requete_calendrier="$(curl --silent --show-error --fail --max-time 10 "$site/")" || echec "le calendrier ne répond pas."
echo "$requete_calendrier" | grep -o '/reserver/[0-9]*T[0-9]*Z' | sed 's|.*/||' > "$dossier/libres"
premier="$(tail -n 1 "$dossier/libres")"
second="$(tail -n 2 "$dossier/libres" | head -n 1)"
[ -n "$premier" ] && [ "$premier" != "$second" ] \
  || echec "créneaux libres" "attendu : au moins 2" "reçu    : $(wc -l < "$dossier/libres")"

echo "== 1. Serveur d'email arrêté =="
journal_worker > "$dossier/journal" || echec "le journal du worker n'a pas pu être lu."
lignes_avant=$(($(wc -l < "$dossier/journal")))
services_touches=oui
docker compose stop mailer 2> "$dossier/docker" < /dev/null || echec "mailer ne s'arrête pas." "$(cat "$dossier/docker")"
client="$marque-mailer@example.com"
reserver "$premier" "$client"

echo "== 2. Le message reste en base =="
debut=$(date +%s)
# Seules comptent les lignes écrites depuis l'arrêt : un ancien échec ne prouverait rien.
while journal_worker > "$dossier/journal" || echec "le journal du worker n'a pas pu être lu."
  ! tail -n "+$((lignes_avant + 1))" "$dossier/journal" | grep -q "SendConfirmation, rendez-vous $rendez_vous : échec"; do
  [ $(($(date +%s) - debut)) -lt 60 ] \
    || echec "échec d'envoi dans le journal du worker" "attendu : en moins de 60 secondes" "reçu    : aucun" "Voir : docker compose logs worker"
  sleep 1
done
echo "OK : le worker a essayé d'envoyer l'email, et a échoué"
verifier "lignes du journal avec l'adresse du client" 0 "$(grep -cF "$marque" "$dossier/journal")"
# Le temps que Messenger remplace le message par sa nouvelle tentative, prévue 10 secondes plus tard.
sleep 2
verifier "confirmations en file après l'échec" 1 "$(confirmations_en_file)"

echo "== 3. Serveur d'email redémarré =="
debut=$(date +%s)
docker compose start mailer 2> "$dossier/docker" < /dev/null || echec "mailer ne redémarre pas." "$(cat "$dossier/docker")"
# Le seul moment où Mailpit a le droit de ne pas répondre.
until curl --silent --fail --max-time 5 -o /dev/null "$mailpit/api/v1/info"; do
  [ $(($(date +%s) - debut)) -lt 30 ] || echec "Mailpit ne répond pas 30 secondes après son redémarrage." "Voir : docker compose logs mailer"
  sleep 1
done
attendre_email "$client" 120

echo "== 4. Worker arrêté, puis redémarré =="
debut=$(date +%s)
docker compose stop worker 2> "$dossier/docker" < /dev/null || echec "worker ne s'arrête pas." "$(cat "$dossier/docker")"
duree=$(($(date +%s) - debut))
code_worker="$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$(docker compose ps -aq worker < /dev/null)")"
verifier "arrêt propre du worker" "exited 0" "$code_worker"
[ "$duree" -lt 5 ] || echec "durée de l'arrêt du worker" "attendu : moins de 5 secondes" "reçu    : $duree secondes"
client="$marque-worker@example.com"
reserver "$second" "$client"
sleep 3
compter_emails "$client"
verifier "emails reçus sans worker" 0 "$emails"
verifier "confirmations en file sans worker" 1 "$(confirmations_en_file)"
debut=$(date +%s)
docker compose start worker 2> "$dossier/docker" < /dev/null || echec "worker ne redémarre pas." "$(cat "$dossier/docker")"
attendre_email "$client" 60

echo "OK : aucun email perdu."
