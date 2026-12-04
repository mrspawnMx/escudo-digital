#!/usr/bin/env bash
# Prueba de humo de Escudo Digital: recorre los flujos principales contra un servidor en marcha.
# Uso: BASE_URL=http://127.0.0.1:8000 SETUP_TOKEN=... ./tests/smoke_test.sh
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
SETUP_TOKEN="${SETUP_TOKEN:-}"
JAR_GUEST="$(mktemp)"; JAR_USER="$(mktemp)"; JAR_TECH="$(mktemp)"
trap 'rm -f "$JAR_GUEST" "$JAR_USER" "$JAR_TECH"' EXIT
PASS=0; FAIL=0

check() {  # check "descripcion" "texto esperado" "respuesta"
    if grep -q -- "$2" <<<"$3"; then echo "  OK   $1"; PASS=$((PASS+1));
    else echo "  FALLA $1"; echo "        esperado: $2"; echo "        obtenido: ${3:0:300}"; FAIL=$((FAIL+1)); fi
}
token_from() {  # extrae el token CSRF de una página
    curl -s -c "$2" -b "$2" "$BASE_URL/$1" | grep -o 'name="csrf"[^>]*value="[^"]*"\|name="csrf-token" content="[^"]*"' | head -1 | sed -E 's/.*(value|content)="([^"]*)".*/\2/'
}
api() {  # api JAR TOKEN JSON
    curl -s -w ' HTTP%{http_code}' -b "$1" -c "$1" -H 'Content-Type: application/json' -H "X-CSRF-Token: $2" \
         -X POST "$BASE_URL/api.php" --data "$3"
}

echo "1. Preparación del sistema"
T=$(token_from setup.php "$JAR_TECH")
R=$(curl -s -b "$JAR_TECH" -c "$JAR_TECH" -X POST "$BASE_URL/setup.php" \
    --data-urlencode "csrf=$T" --data-urlencode "token=$SETUP_TOKEN" --data-urlencode "alias=soporte" \
    --data-urlencode "nombre=Responsable" --data-urlencode "password=Soporte2026!" \
    --data-urlencode "demo_email=prueba@escudo.test" --data-urlencode "demo_password=Prueba2026!")
check "setup crea la estructura (o ya estaba bloqueado)" 'preparado' "$R"

echo "2. Estado del servicio"
check "status responde con base disponible" '"database": "available"' "$(curl -s "$BASE_URL/api.php?action=status")"

echo "3. Invitado: un análisis gratuito"
T=$(token_from index.php "$JAR_GUEST")
check "rechaza petición sin token CSRF" 'HTTP403' "$(api "$JAR_GUEST" "" '{"action":"analyze","type":"mensaje","content":"hola"}')"
R=$(api "$JAR_GUEST" "$T" '{"action":"analyze","type":"mensaje","content":"URGENTE: tu cuenta será suspendida. Verifica tu contraseña y paga en http://secure-login.example.com"}')
check "primer análisis de invitado" '"risk": "critico"' "$R"
check "segundo análisis bloqueado" 'requires_auth' "$(api "$JAR_GUEST" "$T" '{"action":"analyze","type":"url","content":"https://bit.ly/x"}')"

echo "4. Usuario registrado"
T=$(token_from login.php "$JAR_USER")
R=$(curl -s -L -b "$JAR_USER" -c "$JAR_USER" -X POST "$BASE_URL/login.php" \
    --data-urlencode "csrf=$T" --data-urlencode "email=prueba@escudo.test" --data-urlencode "password=Prueba2026!")
check "inicio de sesión del usuario de prueba" 'Historial reciente' "$R"
T=$(token_from dashboard.php "$JAR_USER")
R=$(api "$JAR_USER" "$T" '{"action":"analyze","type":"url","content":"http://bit.ly/promo"}')
check "análisis de URL acortada sin cifrado" '"score": 30' "$R"
ID=$(grep -o '"id": "[^"]*"' <<<"$R" | head -1 | cut -d'"' -f4)
check "reporte asociado al análisis" 'Reporte enviado' "$(api "$JAR_USER" "$T" "{\"action\":\"report\",\"analysis_id\":\"$ID\",\"message\":\"Me llegó por SMS\"}")"
check "encuesta de satisfacción" 'Gracias' "$(api "$JAR_USER" "$T" "{\"action\":\"satisfaction\",\"analysis_id\":\"$ID\",\"rating\":5,\"comment\":\"Claro\"}")"
check "valida calificación fuera de rango" 'HTTP400' "$(api "$JAR_USER" "$T" '{"action":"satisfaction","rating":9}')"
check "el historial muestra el análisis" "$ID" "$(curl -s -b "$JAR_USER" "$BASE_URL/dashboard.php")"

echo "5. Centro de control"
T=$(token_from staff/access.php "$JAR_TECH")
R=$(curl -s -L -b "$JAR_TECH" -c "$JAR_TECH" -X POST "$BASE_URL/staff/access.php" \
    --data-urlencode "csrf=$T" --data-urlencode "alias=soporte" --data-urlencode "password=Soporte2026!")
check "acceso interno" 'Actividad del sistema' "$R"
check "el reporte aparece pendiente" 'Me llegó por SMS' "$R"

echo "6. Protección de archivos"
check "schema.sql no es descargable" '403\|404' "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/install/schema.sql")"

echo
echo "Resultado: $PASS correctas, $FAIL con falla"
[ "$FAIL" -eq 0 ]
