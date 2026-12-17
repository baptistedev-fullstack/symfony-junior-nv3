#!/usr/bin/env bash
# Usage : bash tests/verifier-postgresql.sh <adresse du site> <adresse de Mailpit>
#
# Vérifie le site réellement servi, avec sa vraie base, son vrai worker et un vrai client HTTP : calendrier,
# réservation, refus, réservations simultanées du même créneau, email reçu et annulation par le lien signé.
# Les tests PHPUnit couvrent le détail.
#
# Chaque contrôle est affiché. Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue.
# Un échec de curl ou de Docker est aussi un échec : le script ne peut pas réussir sans réponse.
#
# Il supprime à la fin, même après un échec, les rendez-vous, les messages et les emails qu'il a créés : ce sont
# les adresses « controle-postgresql-... ». L'adresse du site doit être celle de DEFAULT_URI, car la signature la couvre.
# Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors).
set -u

usage='Usage : bash tests/verifier-postgresql.sh http://localhost:8080 http://localhost:8026'
site="${1:?$usage}"
site="${site%/}"
mailpit="${2:?$usage}"
mailpit="${mailpit%/}"

# docker compose lit le compose.yaml du projet, d'où que le script soit lancé.
cd "$(dirname "$0")/.." || exit 1

prefixe='controle-postgresql-'
marque="$prefixe$(date +%s)-$$"
attente_email=60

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

# Le code de sortie reste celui du script, sauf si le nettoyage échoue après un succès.
nettoyer() {
  code=$?
  trap '' INT TERM HUP
  trap - EXIT
  # Les messages d'abord : ils ne contiennent que l'identifiant du rendez-vous.
  sql "DELETE FROM messenger_messages m USING appointment a
         WHERE a.email LIKE '$prefixe%' AND strpos(m.body, 'appointmentId\\\";i:' || a.id || ';') > 0;
       DELETE FROM appointment WHERE email LIKE '$prefixe%'" \
    && curl --silent --show-error --fail --max-time 10 -o /dev/null --request DELETE "$mailpit/api/v1/search?query=to:$prefixe" \
    || { echo "ÉCHEC : nettoyage incomplet, il reste des données « $prefixe... »." >&2; [ "$code" -ne 0 ] || code=1; }
  rm -rf "$dossier"
  exit "$code"
}
trap nettoyer EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

# Le site et Mailpit doivent répondre avant le premier contrôle.
for adresse in "$site/" "$mailpit/api/v1/info"; do
  curl --silent --show-error --retry 10 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$adresse" \
    || echec "$adresse ne répond pas."
done

# Vide le compteur des réservations (20 par heure et par adresse), pour pouvoir relancer le script dans la même heure.
docker compose exec -T app php bin/console cache:pool:clear cache.rate_limiter > "$dossier/compteur" 2>&1 < /dev/null \
  || echec "le compteur des réservations n'a pas pu être vidé." "$(cat "$dossier/compteur")"

# requete <fichier du corps> <options de curl...> -> écrit le statut dans $statut et les en-têtes dans $dossier/entetes.
# curl ne suit pas les redirections : on contrôle chaque réponse telle quelle.
# L'adresse est le dernier argument. Un échec l'affiche sans ce qui suit « ? » : la signature d'un lien suffit
# pour annuler, et les journaux de la CI sont publics.
requete() {
  corps="$1"
  shift
  statut="$(curl --silent --show-error --max-time 10 -D "$dossier/entetes" -o "$corps" -w '%{http_code}' "$@")" \
    || { code_curl=$?; adresse="${!#}"; echec "curl a échoué (code $code_curl) pour : ${adresse%%\?*}"; }
}

# Valeur d'un en-tête de la dernière réponse, sans retour chariot.
entete() {
  grep -i "^$1:" "$dossier/entetes" | head -n 1 | sed "s/^[^:]*: *//" | tr -d '\r'
}

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

verifier_sql() {
  recu="$(sql "$3")" || echec "$1" "la base n'a pas répondu"
  verifier "$1" "$2" "$recu"
}

# Écrit dans $dossier/libres les créneaux libres du calendrier, un par ligne.
lire_calendrier() {
  requete "$dossier/accueil" "$site/"
  [ "$statut" = "200" ] || echec "calendrier" "attendu : 200" "reçu    : $statut"
  grep -o '/reserver/[0-9]*T[0-9]*Z' "$dossier/accueil" | sed 's|.*/||' > "$dossier/libres"
}

verifier_creneau() {
  lire_calendrier
  # Sans aucun créneau libre, la page est peut-être vide ou changée : elle ne prouve pas que celui-ci est pris.
  [ -s "$dossier/libres" ] || echec "$1" "attendu : au moins un créneau libre dans le calendrier" "reçu    : aucun"
  if grep -qx "$2" "$dossier/libres"; then recu=libre; else recu=pris; fi
  verifier "$1" "$3" "$recu"
}

# Envoi sans navigateur : jeton fixe et en-tête Origin, c'est la protection CSRF sans état de Symfony.
# reserver <créneau> <adresse email> <origine>
reserver() {
  requete "$dossier/corps" --request POST --header "Origin: $3" \
    --data-raw 'booking[name]=Contrôle' --data-raw "booking[email]=$2" --data-raw 'booking[_token]=csrf-token' \
    "$site/reserver/$1"
}

# Écrit dans $emails le nombre d'emails reçus par une adresse. Échoue si Mailpit ne répond pas : ce n'est pas « 0 email ».
compter_emails() {
  emails="$(curl --silent --show-error --fail --max-time 10 "$mailpit/api/v1/search?query=to:$1")" \
    || echec "Mailpit ne répond pas sur $mailpit (code $? de curl)." "Voir : docker compose ps mailer"
  emails="$(echo "$emails" | sed -n 's/.*"messages_count":\([0-9]*\).*/\1/p')"
  [ -n "$emails" ] || echec "réponse de Mailpit illisible" "attendu : un nombre d'emails (messages_count)" "reçu    : aucun"
}

# attendre_emails <adresse> <nombre>
attendre_emails() {
  fin=$(($(date +%s) + attente_email))
  while compter_emails "$1"; [ "$emails" != "$2" ]; do
    [ "$(date +%s)" -lt "$fin" ] \
      || echec "email pour $1" "attendu : $2 au bout de $attente_email secondes au plus" "reçu    : $emails" \
        "Le worker tourne-t-il ? docker compose logs worker"
    sleep 1
  done
}

echo "== Calendrier =="
lire_calendrier
echo "OK : calendrier -> 200"
# Les derniers créneaux : leur lien d'annulation n'expire pas pendant le contrôle.
creneau="$(tail -n 1 "$dossier/libres")"
autre="$(tail -n 2 "$dossier/libres" | head -n 1)"
[ -n "$creneau" ] && [ "$creneau" != "$autre" ] \
  || echec "créneaux libres" "attendu : au moins 2" "reçu    : $(wc -l < "$dossier/libres")"

echo "== Réservation =="
client="$marque-client@example.com"
reserver "$creneau" "$client" "$site"
verifier "réservation" 303 "$statut"
verifier "page suivante" /reservation-enregistree "$(entete location)"
verifier_creneau "créneau réservé, dans le calendrier" "$creneau" pris
reserver "$creneau" "$marque-second@example.com" "$site"
verifier "même créneau" 409 "$statut"
reserver "$autre" "$marque-origine@example.com" https://autre-site.example
verifier "formulaire envoyé depuis un autre site" 422 "$statut"
reserver "$autre" "$marque-invalide" "$site"
verifier "adresse email invalide" 422 "$statut"
verifier_sql "rendez-vous enregistrés, refus compris" 1 "SELECT count(*) FROM appointment WHERE email LIKE '$marque%'"

echo "== Cinq réservations simultanées du même créneau =="
envois=''
for numero in 1 2 3 4 5; do
  curl --silent --show-error --max-time 30 -o /dev/null -w '%{http_code}\n' --request POST --header "Origin: $site" \
    --data-raw 'booking[name]=Contrôle' --data-raw "booking[email]=$marque-parallele-$numero@example.com" \
    --data-raw 'booking[_token]=csrf-token' "$site/reserver/$autre" > "$dossier/parallele-$numero" &
  envois="$envois $!"
done
for envoi in $envois; do
  wait "$envoi" || echec "un des cinq envois simultanés n'a pas eu de réponse."
done
verifier_sql "rendez-vous sur ce créneau" 1 "SELECT count(*) FROM appointment WHERE email LIKE '$marque-parallele-%'"
verifier "réponses" "303 409 409 409 409" "$(cat "$dossier"/parallele-* | sort | paste -sd ' ' -)"

echo "== Email et annulation =="
attendre_emails "$client" 1
echo "OK : email de confirmation reçu"
curl --silent --show-error --fail --max-time 10 -o "$dossier/email" "$mailpit/view/latest.txt?query=to:$client" \
  || echec "l'email n'a pas pu être lu dans Mailpit."
lien="$(tr -d '\r' < "$dossier/email" | grep -o 'https\{0,1\}://[^ ]*/annuler/[^ ]*' | head -n 1)"
case "$lien" in
  "$site"/annuler/*_hash=?*) echo "OK : lien d'annulation sur $site" ;;
  *) echec "lien d'annulation dans l'email" "attendu : $site/annuler/...&_hash=..." "reçu    : ${lien%%\?*}" ;;
esac
signature="${lien##*_hash=}"
signature="${signature%%&*}"

requete "$dossier/corps" "${lien}x"
verifier "lien modifié" 404 "$statut"
requete "$dossier/corps" "$lien"
verifier "lien ouvert (GET)" 200 "$statut"
verifier_creneau "créneau après l'ouverture du lien" "$creneau" pris
requete "$dossier/corps" --request POST "$lien"
verifier "annulation (POST)" 303 "$statut"
verifier_creneau "créneau après l'annulation" "$creneau" libre
attendre_emails "$client" 2
echo "OK : email d'annulation reçu"

echo "== Journaux =="
# Le lien vient d'être ouvert trois fois : sa signature, qui suffit pour annuler, ne doit être écrite nulle part.
docker compose logs --no-color app worker > "$dossier/journaux" < /dev/null || echec "les journaux n'ont pas pu être lus."
[ -s "$dossier/journaux" ] || echec "les journaux sont vides : le contrôle ne prouverait rien."
verifier "lignes avec la signature du lien" 0 "$(grep -cF -e "$signature" "$dossier/journaux")"
verifier "lignes avec l'adresse du client" 0 "$(grep -cF -e "$marque" "$dossier/journaux")"

echo "OK : tous les contrôles du site passent."
