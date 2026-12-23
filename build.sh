#!/usr/bin/env bash
# =============================================================================
#  build.sh — ERT Appointment (Lite) dağıtım ZIP oluşturucusu
#
#  Kullanım:
#    chmod +x build.sh
#    ./build.sh              # sürümü plugin header'dan okur
#    ./build.sh 1.2.0        # sürümü elle belirle
#    ./build.sh --skip-npm   # JS derlemesini atla (hızlı test)
#    ./build.sh --no-local-sync   # yerel WP klasörü senkronunu kapat
#
#  Yerel senkron yalnızca ERT_LOCAL_SYNC_TARGET tanımlıysa yapılır, ör.
#    export ERT_LOCAL_SYNC_TARGET="D:/xampp/htdocs/<site>/wp-content/plugins/ert-appointment"
#
#  Çıktı:
#    dist/ert-appointment-v<sürüm>.zip
#
#  Yapılanlar:
#    1. Plugin header'dan sürüm okunur.
#    2. npm ci + vite build (JS/CSS derleme).
#    3. composer install --no-dev (mevcutsa).
#    4. Geliştirme dosyaları dışarıda bırakılarak dosyalar hazırlanır.
#       Çeviri dosyaları (.po/.mo/.json/.l10n.php) ZIP'e girmez; çeviriler
#       translate.wordpress.org'dan gelir. Yalnızca .pot dosyası kalır.
#    5. Build içeriği değiştiyse yerel WP plugin klasörü güncellenir
#       (ERT_LOCAL_SYNC_TARGET tanımlıysa).
#    6. ZIP oluşturulur; SHA-256 checksum ve içerik listesi yazdırılır.
# =============================================================================

set -euo pipefail

# ── Renkler ──────────────────────────────────────────────────────────────────
RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'
CYAN='\033[0;36m'; BOLD='\033[1m'; NC='\033[0m'

step()  { echo -e "${CYAN}  →${NC} $*"; }
ok()    { echo -e "${GREEN}  ✓${NC} $*"; }
warn()  { echo -e "${YELLOW}  ⚠${NC} $*"; }
die()   { echo -e "${RED}  ✗${NC} $*" >&2; exit 1; }
title() { echo -e "\n${BOLD}$*${NC}"; }

normalize_path() {
    local input="$1"
    input="${input//\\//}"
    printf '%s' "$input"
}

hash_cmd() {
    if command -v sha256sum &>/dev/null; then
        echo "sha256sum"
    elif command -v shasum &>/dev/null; then
        echo "shasum -a 256"
    else
        echo ""
    fi
}

compute_dir_fingerprint() {
    local dir="$1"
    local hc
    hc="$(hash_cmd)"

    if [[ -z "$hc" ]]; then
        echo ""
        return 0
    fi

    (
        cd "$dir"
        find . -type f -print0 \
            | LC_ALL=C sort -z \
            | xargs -0 $hc
    ) | $hc | awk '{print $1}'
}

# ── Argüman ayrıştırma ────────────────────────────────────────────────────────
SKIP_NPM=false
LOCAL_SYNC=true
VERSION_ARG=""

for arg in "$@"; do
    case "$arg" in
        --skip-npm) SKIP_NPM=true ;;
        --no-local-sync) LOCAL_SYNC=false ;;
        --*)        warn "Bilinmeyen flag: $arg — yoksayılıyor" ;;
        *)          VERSION_ARG="$arg" ;;
    esac
done

# ── Sabitler ─────────────────────────────────────────────────────────────────
PLUGIN_SLUG="ert-appointment"
MAIN_FILE="${PLUGIN_SLUG}.php"
ROOT_DIR="$(cd "$(dirname "$0")" && pwd)"
DIST_DIR="${ROOT_DIR}/dist"
TMP_DIR="$(mktemp -d)"
LOCAL_SYNC_TARGET="${ERT_LOCAL_SYNC_TARGET:-}"
[[ -n "$LOCAL_SYNC_TARGET" ]] || LOCAL_SYNC=false
FINGERPRINT_DIR="${ROOT_DIR}/.build-cache"
FINGERPRINT_FILE="${FINGERPRINT_DIR}/${PLUGIN_SLUG}.sync.sha256"

# Dağıtım ZIP'ine dahil EDİLMEYECEK dosya/klasörler
EXCLUDES=(
    ".git"
    ".gitignore"
    ".gitattributes"
    ".github"
    ".dev-files"
    ".cursorrules"
    ".curssorrules"
    ".vscode"
    ".editorconfig"
    ".prettierignore"
    ".prettierrc"
    "node_modules"
    ".venv"
    "venv"
    "env"
    "tests"
    "*.sh"
    "phpunit.xml*"
    ".phpunit.result.cache"
    ".phpunit.cache"
    "phpcs.xml*"
    "phpstan.neon*"
    "*.lock"
    "*.log"
    "*.zip"
    "*.tar"
    "*.bak"
    ".DS_Store"
    "Thumbs.db"
    "*.orig"
    # package.json + vite.config.js stay in the ZIP: WordPress.org requires
    # the build tooling for the compiled assets/dist bundle to be reviewable.
    "package-lock.json"
    ".env"
    ".env.*"
    "*.map"
    "scripts"
    "docs"
    "documentation"
    # WordPress.org listing assets (banners, icons, screenshots) go to SVN /assets, not the ZIP.
    ".wordpress-org"
    ".build-cache"
    "test-results"
    "WPORG_PRECHECK.md"
    "repomix-output.xml"
    "repomix-output.md"
    "repomix-generator.php"
    "repomix-generator.bat"
    "*.docx"
    "*.html"
    # Translations come from translate.wordpress.org; only the .pot file ships.
    "*.po"
    "*.mo"
    "*.l10n.php"
    "languages/*.json"
    # Repository documents.
    "README.md"
    "CHANGELOG.md"
    "HANDOFF.md"
    "CLAUDE.md"
    ".claude"
)

# ── Sürüm ────────────────────────────────────────────────────────────────────
if [[ -n "$VERSION_ARG" ]]; then
    VERSION="$VERSION_ARG"
    step "Sürüm (argümandan): ${VERSION}"
else
    VERSION=$(grep -m1 '^ \* Version:' "${ROOT_DIR}/${MAIN_FILE}" \
        | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
    [[ -n "$VERSION" ]] || die "Sürüm okunamadı. './build.sh 1.0.0' şeklinde geçin."
    step "Sürüm (header'dan): ${VERSION}"
fi

ARCHIVE="${DIST_DIR}/${PLUGIN_SLUG}-v${VERSION}.zip"
STAGE="${TMP_DIR}/${PLUGIN_SLUG}"

sync_to_local_wp() {
    local source_dir="$1"
    local target_dir
    local current_fp=""
    local last_fp=""

    if ! $LOCAL_SYNC; then
        warn "Yerel WP senkronu kapalı (--no-local-sync veya ERT_LOCAL_SYNC_TARGET tanımlı değil)"
        return 0
    fi

    target_dir="$(normalize_path "$LOCAL_SYNC_TARGET")"
    mkdir -p "$FINGERPRINT_DIR"

    current_fp="$(compute_dir_fingerprint "$source_dir")"
    if [[ -f "$FINGERPRINT_FILE" ]]; then
        last_fp="$(cat "$FINGERPRINT_FILE" 2>/dev/null || true)"
    fi

    if [[ -n "$current_fp" && "$current_fp" == "$last_fp" ]]; then
        ok "Yerel WP senkronu atlandı (build içeriği değişmedi)"
        return 0
    fi

    step "Yerel WP senkronu: ${target_dir}"
    mkdir -p "$(dirname "$target_dir")"

    if command -v rsync &>/dev/null; then
        rsync -a --delete "${source_dir}/" "${target_dir}/"
    else
        rm -rf "$target_dir"
        mkdir -p "$target_dir"
        cp -r "${source_dir}/." "$target_dir/"
    fi

    if [[ -n "$current_fp" ]]; then
        printf '%s' "$current_fp" > "$FINGERPRINT_FILE"
    fi

    ok "Yerel WP plugin klasörü güncellendi"
}

# ── Başlık ───────────────────────────────────────────────────────────────────
title "══════════════════════════════════════════"
title "  ERT Appointment (Lite)  —  v${VERSION}"
title "══════════════════════════════════════════"
echo  "  Kaynak : ${ROOT_DIR}"
echo  "  Çıktı  : ${ARCHIVE}"
echo  "  Local Sync: ${LOCAL_SYNC_TARGET:-kapalı}"
$SKIP_NPM && echo -e "  ${YELLOW}--skip-npm aktif${NC}"

# ── Ön kontroller ────────────────────────────────────────────────────────────
title "Ön kontroller"

[[ -f "${ROOT_DIR}/${MAIN_FILE}" ]] || die "Ana plugin dosyası bulunamadı: ${MAIN_FILE}"
ok "Ana dosya: ${MAIN_FILE}"

# zip veya 7z kontrolü
ZIP_CMD=""
if command -v zip &>/dev/null; then
    ZIP_CMD="zip"
    ok "zip mevcut"
elif command -v 7z &>/dev/null; then
    ZIP_CMD="7z"
    ok "7z (7-Zip) mevcut"
else
    die "Ne 'zip' ne de '7z' bulunamadı. Lütfen 7-Zip yükleyin: https://www.7-zip.org/"
fi

if ! $SKIP_NPM; then
    command -v node &>/dev/null || die "'node' bulunamadı. --skip-npm kullanabilirsiniz."
    command -v npm  &>/dev/null || die "'npm' bulunamadı."
    ok "Node.js: $(node -v)"
fi

# ── JS/CSS Derleme (Vite) ─────────────────────────────────────────────────────
title "JS/CSS Derleme"

if $SKIP_NPM; then
    warn "JS derleme atlandı (--skip-npm)"
    [[ -d "${ROOT_DIR}/assets/dist" ]] \
        && ok "Mevcut assets/dist/ kullanılacak" \
        || warn "assets/dist/ bulunamadı — önceden derlenmiş dosya yok!"
else
    step "npm ci..."
    (cd "${ROOT_DIR}" && npm ci --silent)
    ok "Bağımlılıklar yüklendi"

    step "vite build..."
    (cd "${ROOT_DIR}" && npm run build)
    ok "JS/CSS derlendi → assets/dist/"
fi

# ── Composer (--no-dev) ───────────────────────────────────────────────────────
title "Composer"

if command -v composer &>/dev/null && [[ -f "${ROOT_DIR}/composer.json" ]]; then
    step "composer install --no-dev --optimize-autoloader..."
    (cd "${ROOT_DIR}" && composer install --no-dev --optimize-autoloader --quiet)
    ok "Vendor yüklendi (dev paketler hariç)"
    # vendor/ dahil edilecek şekilde exclude listesinden çıkar
    EXCLUDES=("${EXCLUDES[@]/vendor/}")
else
    warn "composer bulunamadı veya composer.json yok — vendor/ atlanıyor"
fi

# ── Dosyaları hazırla ────────────────────────────────────────────────────────
title "Dosyalar hazırlanıyor"

mkdir -p "$STAGE"

if command -v rsync &>/dev/null; then
    RSYNC_EX=()
    for ex in "${EXCLUDES[@]}"; do [[ -n "$ex" ]] && RSYNC_EX+=(--exclude="$ex"); done
    # Kök seviyedeki dist/ klasörünü hariç tut (önceki build çıktıları),
    # ancak assets/dist/ içindeki derlenmiş JS bundle'larını DAHİL ET.
    rsync -a --quiet --exclude="/dist" "${RSYNC_EX[@]}" "${ROOT_DIR}/" "${STAGE}/"
else
    # rsync yoksa tar ile kopyala: hariç tutulanlar (node_modules, *.docx vb.)
    # hiç okunmaz, böylece kilitli/açık dosyalar build'i bozmaz.
    TAR_EX=(--exclude="./dist")
    for ex in "${EXCLUDES[@]}"; do [[ -n "$ex" ]] && TAR_EX+=(--exclude="$ex"); done
    (cd "${ROOT_DIR}" && tar -cf - "${TAR_EX[@]}" .) | (cd "${STAGE}" && tar -xf -)
fi

# Güvenlik ağı: dağıtımda asla bulunmaması gereken geliştirme/artık dosyaları kaldır.
rm -rf "${STAGE}/scripts" 2>/dev/null || true
rm -rf "${STAGE}/docs" 2>/dev/null || true
rm -rf "${STAGE}/test-results" 2>/dev/null || true
rm -f "${STAGE}/.cursorrules" 2>/dev/null || true
rm -f "${STAGE}/.curssorrules" 2>/dev/null || true
rm -f "${STAGE}/WPORG_PRECHECK.md" 2>/dev/null || true
rm -f "${STAGE}/repomix-output.xml" 2>/dev/null || true
rm -f "${STAGE}/phpcs.xml.dist" 2>/dev/null || true
find "${STAGE}" -maxdepth 1 -type f \( -name "*.docx" -o -name "*.html" \) -delete 2>/dev/null || true
find "${STAGE}/languages" -type f ! -name "*.pot" -delete 2>/dev/null || true

# Son kontrol: dizin kurallarına aykırı bir dosya kaldıysa ZIP oluşturulmaz.
FORBIDDEN="$(cd "$STAGE" && find . \( -name ".*" ! -name "." -o -name "*.po" -o -name "*.mo" -o -name "*.l10n.php" \
    -o -name "*.sh" -o -name "*.bat" -o -name "*.ps1" -o -name "*.docx" -o -name "node_modules" -o -name "tests" \) -print)"
[[ -z "$FORBIDDEN" ]] || die "Dağıtıma girmemesi gereken dosyalar var:
${FORBIDDEN}"

[[ -f "${STAGE}/${MAIN_FILE}" ]] || die "Hazırlama başarısız — ${MAIN_FILE} stage'de yok"
ok "Dosyalar hazırlandı"

# ── Yerel WordPress plugin senkronu ─────────────────────────────────────────
title "Yerel WP senkronu"
sync_to_local_wp "$STAGE"

# ── ZIP oluştur ───────────────────────────────────────────────────────────────
title "ZIP oluşturuluyor"

mkdir -p "$DIST_DIR"
rm -f "$ARCHIVE"
if [[ "$ZIP_CMD" == "zip" ]]; then
    (cd "$TMP_DIR" && zip -r "$ARCHIVE" "${PLUGIN_SLUG}/" -x "*/.DS_Store" -x "*/__MACOSX/*" -q)
else
    # 7z kullan - Windows path düzeltmesi ile
    (cd "$TMP_DIR" && 7z a -tzip "$ARCHIVE" "${PLUGIN_SLUG}/" -x!"*/.DS_Store" -x!"*/__MACOSX/*" -bb0)
fi
ok "Oluşturuldu: $(basename "$ARCHIVE")"

# ── Doğrulama ────────────────────────────────────────────────────────────────
title "Doğrulama"

SIZE=$(du -sh "$ARCHIVE" | cut -f1)
step "Boyut: ${SIZE}"

if command -v sha256sum &>/dev/null; then
    SUM=$(sha256sum "$ARCHIVE" | awk '{print $1}')
elif command -v shasum &>/dev/null; then
    SUM=$(shasum -a 256 "$ARCHIVE" | awk '{print $1}')
fi
[[ -n "${SUM:-}" ]] && ok "SHA-256: ${SUM}"

step "İçerik (ilk 40 satır):"
if [[ "$ZIP_CMD" == "zip" ]]; then
    zip -sf "$ARCHIVE" | head -40
else
    7z l "$ARCHIVE" | tail -n +20 | head -40
fi

# ── Temizlik ─────────────────────────────────────────────────────────────────
rm -rf "$TMP_DIR"

echo ""
echo -e "${GREEN}${BOLD}  ✓ Build tamamlandı!${NC}"
echo    "  📦  ${ARCHIVE}"
echo ""