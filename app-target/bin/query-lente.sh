#!/usr/bin/env bash
# Le istruzioni lente che costano di più in tutto, sommate per forma.
#
# Uso:
#   bash bin/query-lente.sh                    legge il registro predefinito
#   bash bin/query-lente.sh --log=/percorso    legge quel registro
#   bash bin/query-lente.sh --prime=20         quante istruzioni stampare
#
# Usa pt-query-digest o mysqldumpslow se ci sono, altrimenti l'awk di questo file.
# Uscite: 0 analisi stampata, 2 registro assente o illeggibile, 3 nessuna query lenta.

set -uo pipefail

REGISTRO="${WF_SLOW_LOG:-/var/log/mysql/mysql-slow.log}"
PRIME=10

for argomento in "$@"; do
    case "$argomento" in
        --log=*) REGISTRO="${argomento#--log=}" ;;
        --prime=*) PRIME="${argomento#--prime=}" ;;
        *)
            printf 'Argomento non riconosciuto: %s\n' "$argomento" >&2
            exit 2
            ;;
    esac
done

case "$PRIME" in
    ''|*[!0-9]*)
        printf 'Il numero di istruzioni da stampare non è un intero: %s\n' "$PRIME" >&2
        exit 2
        ;;
esac

if [ ! -r "$REGISTRO" ]; then
    printf 'Registro delle query lente non leggibile: %s\n' "$REGISTRO" >&2
    printf 'Dove sta lo dice il database: SHOW VARIABLES LIKE "slow_query_log_file"\n' >&2
    exit 2
fi

printf 'Registro: %s\n' "$REGISTRO"
printf 'Prime %s istruzioni per tempo totale.\n\n' "$PRIME"

if command -v pt-query-digest >/dev/null 2>&1; then
    printf 'Aggregazione con pt-query-digest.\n\n'
    pt-query-digest --limit "$PRIME" "$REGISTRO"
    exit 0
fi

if command -v mysqldumpslow >/dev/null 2>&1; then
    printf 'Aggregazione con mysqldumpslow, ordinata per tempo totale.\n\n'
    mysqldumpslow -s t -t "$PRIME" "$REGISTRO"
    exit 0
fi

printf 'Aggregazione con awk: pt-query-digest e mysqldumpslow non sono installati.\n\n'

TROVATE=$(awk -v prime="$PRIME" '
    /^# Query_time:/ {
        durata = $3
        testo = ""
        next
    }
    /^#/ { next }
    /^SET timestamp=/ { next }
    /^use / { next }
    {
        riga = $0
        gsub(/^[ \t]+|[ \t]+$/, "", riga)

        if (riga == "") {
            next
        }

        testo = (testo == "" ? riga : testo " " riga)

        if (riga !~ /;$/) {
            next
        }

        forma = testo
        gsub(/\047[^\047]*\047/, "?", forma)
        gsub(/"[^"]*"/, "?", forma)
        gsub(/[0-9]+/, "?", forma)
        gsub(/\?[?, ]*\?/, "?", forma)
        gsub(/[ \t]+/, " ", forma)

        totale[forma] += durata
        conteggio[forma] += 1
        testo = ""
    }
    END {
        quante = 0

        for (forma in totale) {
            quante += 1
        }

        if (quante == 0) {
            exit 0
        }

        printf "%12s %8s %12s  %s\n", "tempo tot.", "volte", "tempo med.", "istruzione"

        for (giro = 1; giro <= prime && giro <= quante; giro++) {
            massimo = ""

            for (forma in totale) {
                if (forma in fatte) {
                    continue
                }

                if (massimo == "" || totale[forma] > totale[massimo]) {
                    massimo = forma
                }
            }

            if (massimo == "") {
                break
            }

            fatte[massimo] = 1
            printf "%12.3f %8d %12.3f  %s\n", \
                totale[massimo], conteggio[massimo], totale[massimo] / conteggio[massimo], \
                substr(massimo, 1, 160)
        }
    }
' "$REGISTRO")

if [ -z "$TROVATE" ]; then
    printf 'Nessuna query lenta nel registro: nessuna istruzione ha superato la soglia.\n' >&2
    exit 3
fi

printf '%s\n' "$TROVATE"
