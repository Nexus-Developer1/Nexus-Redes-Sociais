#!/usr/bin/env bash
# ============================================================
# Painel de aprovação NEXUS Redes Sociais — instalação/atualização no servidor.
#
#   sudo APROVADOR_PASSWORD='...' bash instalar-servidor.sh ~/painel-deploy/painel.tgz
#   (copiar o .tgz para uma pasta só da conta que instala, nunca para /tmp: este script corre como root)
#
# Segue o padrão das outras aplicações do servidor:
#   - utilizador próprio (app-social), pool PHP-FPM próprio, base PostgreSQL própria
#   - com PORTAL_LIGADO=true no .env: módulo do portal em https://infra.nexus-solutions.pt:9443/redes-sociais
#     (login do portal); a porta 8091 só encaminha para lá
#   - sem isso: só por IP, na porta 8091, com login próprio
# Pode correr-se de novo para atualizar: mantém o .env, a base de dados e os uploads.
# ============================================================
set -euo pipefail

TGZ="${1:?indique o ficheiro .tgz do projeto}"
APP=nexus-redes-sociais
USR=app-social
DIR=/var/www/$APP
PORT=8091
SOCK=/run/php/$APP.sock
DB=nexus_social
DBUSER=app_social
IP=$(hostname -I | awk '{print $1}')

[ "$(id -u)" -eq 0 ] || { echo "Correr com sudo."; exit 1; }

echo "== utilizador"
id "$USR" >/dev/null 2>&1 || useradd --system --home-dir "$DIR" --shell /usr/sbin/nologin "$USR"

echo "== código"
mkdir -p "$DIR"
# Lista dos ficheiros que cada deploy instala (fora da pasta da app e só do root: a app não a pode mudar).
# Um ficheiro que veio no deploy anterior e já não vem neste foi apagado no git: sai também do servidor.
# Só se apagam ficheiros da lista, por isso .env, uploads, storage e vendor nunca são tocados.
LISTAS=/var/lib/$APP-deploy
mkdir -p "$LISTAS"
chown root:root "$LISTAS"
chmod 700 "$LISTAS"
NOVA="$LISTAS/ficheiros.novo"
tar -tzf "$TGZ" | grep -v '/$' | sed 's|^\./||' | LC_ALL=C sort -u > "$NOVA"
[ -s "$NOVA" ] || { echo "O .tgz não tem ficheiros."; exit 1; }
tar -xzf "$TGZ" -C "$DIR"
if [ -f "$LISTAS/ficheiros" ]; then
    LC_ALL=C comm -23 "$LISTAS/ficheiros" "$NOVA" | while IFS= read -r f; do
        case "$f" in ''|/*|../*|*/../*|*/..|.env) continue ;; esac   # só caminhos dentro da pasta, nunca o .env
        if [ -f "$DIR/$f" ] || [ -L "$DIR/$f" ]; then
            rm -f -- "$DIR/$f"
            echo "   apagado (saiu do git): $f"
            rmdir --ignore-fail-on-non-empty -p "$(dirname "$DIR/$f")" 2>/dev/null || true   # pastas que ficaram vazias
        fi
    done
fi
mv "$NOVA" "$LISTAS/ficheiros"
mkdir -p "$DIR"/storage/{logs,framework/{sessions,views,cache/data}} "$DIR"/bootstrap/cache

# pasta própria (não /tmp, que é de todas as contas do servidor)
CACHE=/var/cache/$APP
mkdir -p "$CACHE"
chown "$USR":"$USR" "$CACHE"
chmod 700 "$CACHE"
as_app() { sudo -u "$USR" env HOME="$CACHE" COMPOSER_HOME="$CACHE/composer" "$@"; }
set_env() { # set_env CHAVE valor  (substitui a linha, mesmo comentada, ou acrescenta)
    if grep -qE "^#? ?$1=" "$DIR/.env"; then
        sed -i "s|^#\? \?$1=.*|$1=$2|" "$DIR/.env"
    else
        echo "$1=$2" >> "$DIR/.env"
    fi
}

if [ ! -f "$DIR/.env" ]; then
    echo "== primeira instalação: base de dados e .env"
    DBPASS=$(openssl rand -hex 20)
    sudo -u postgres psql -v ON_ERROR_STOP=1 -qc "CREATE ROLE $DBUSER LOGIN PASSWORD '$DBPASS'"
    sudo -u postgres createdb -O "$DBUSER" "$DB"
    cp "$DIR/.env.example" "$DIR/.env"
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "http://$IP:$PORT"
    set_env LOG_LEVEL warning
    set_env DB_CONNECTION pgsql
    set_env DB_HOST 127.0.0.1
    set_env DB_PORT 5432
    set_env DB_DATABASE "$DB"
    set_env DB_USERNAME "$DBUSER"
    set_env DB_PASSWORD "$DBPASS"
    set_env APROVADOR_PASSWORD ""
fi

echo "== permissões durante a instalação (o composer e o artisan, como $USR, precisam de escrever)"
chown -R "$USR":www-data "$DIR"
find "$DIR" -type d -exec chmod 750 {} +
find "$DIR" -type f -exec chmod 640 {} +
chmod 600 "$DIR/.env"
chmod 750 "$DIR/artisan"

echo "== browser com utilizador próprio (sem acesso ao .env nem ao código)"
# O Chrome abre imagens que vêm de fora (uploads, Pixabay): se um dia houver uma falha nele, quem a explorar
# fica com um utilizador que não lê o .env (chaves) nem consegue mudar o código ou as imagens publicadas.
RUSR=app-render
RDIR=/var/lib/nexus-render
id "$RUSR" >/dev/null 2>&1 || useradd --system --home-dir "$RDIR" --shell /usr/sbin/nologin "$RUSR"
mkdir -p "$RDIR/trabalho"
chown "$RUSR":"$RUSR" "$RDIR"
chmod 755 "$RDIR"
# pasta de trabalho partilhada: a app escreve as páginas, o browser grava as imagens (grupo do browser, setgid)
chown "$USR":"$RUSR" "$RDIR/trabalho"
chmod 2770 "$RDIR/trabalho"
cat > /etc/sudoers.d/$APP-render <<EOF
# NEXUS Redes Sociais: a app ($USR) só pode correr o browser como $RUSR (gerado por instalar-servidor.sh)
$USR ALL=($RUSR) NOPASSWD: /opt/chrome-headless-shell/chrome-headless-shell
EOF
chmod 440 /etc/sudoers.d/$APP-render
visudo -cf /etc/sudoers.d/$APP-render >/dev/null
set_env RENDER_UTILIZADOR "$RUSR"
set_env RENDER_PASTA "$RDIR/trabalho"

echo "== dependências"
cd "$DIR"
as_app composer install --no-dev --optimize-autoloader --no-interaction --no-progress -q
grep -q '^APP_KEY=base64' .env || as_app php artisan key:generate --force -n

echo "== base de dados"
as_app php artisan migrate --force -n
# Só cria o aprovador e os exemplos se ainda não existirem.
as_app env APROVADOR_PASSWORD="${APROVADOR_PASSWORD:-}" php artisan db:seed --force -n

as_app php artisan optimize -n

echo "== permissões finais: o código fica só de leitura para a app (mesmo padrão da advocacia)"
# Dono root, grupo $USR: o PHP-FPM e o cron (que correm como $USR) leem o código e o .env,
# mas não os conseguem alterar. Se um dia houver uma falha que deixe escrever ficheiros
# através do site, não dá para mexer no código do painel.
chown -R root:"$USR" "$DIR"
find "$DIR" -type d -exec chmod 750 {} +
find "$DIR" -type f -exec chmod 640 {} +
chmod 751 "$DIR"            # o Apache só atravessa a pasta (não lista nem lê o código)
chmod 640 "$DIR/.env"
# public/: servida pelo Apache (www-data); tem só o que o site já mostra (CSS, JS, modelos, imagens).
find "$DIR/public" -type d -exec chmod 755 {} +
find "$DIR/public" -type f -exec chmod 644 {} +
# Onde a app escreve: logs e cache (storage, bootstrap/cache) e imagens dos posts e da biblioteca.
for w in storage bootstrap/cache public/imagens-posts; do
    mkdir -p "$DIR/$w"
    chown -R "$USR":"$USR" "$DIR/$w"
done
find "$DIR/storage" "$DIR/bootstrap/cache" -type d -exec chmod 750 {} +
find "$DIR/storage" "$DIR/bootstrap/cache" -type f -exec chmod 640 {} +

echo "== browser para gerar as imagens dos posts (chrome-headless-shell em /opt, só para esta app)"
bash "$DIR/deploy/atualizar-chrome.sh"

echo "== ffmpeg (faz o vídeo dos Reels a partir das imagens do post)"
command -v ffmpeg >/dev/null 2>&1 || DEBIAN_FRONTEND=noninteractive apt-get install -y -q ffmpeg >/dev/null
ffmpeg -version | head -1

echo "== agendador (publica os posts aprovados à hora marcada; sem chave da Meta não faz nada)"
cat > /etc/cron.d/$APP <<EOF
# NEXUS Redes Sociais: tarefas agendadas do Laravel (post:publicar a cada 5 min).
* * * * * $USR cd $DIR && php artisan schedule:run >> /dev/null 2>&1
# Chrome sempre atualizado (correções de segurança): segunda-feira às 04:30.
30 4 * * 1 root bash $DIR/deploy/atualizar-chrome.sh >> /var/log/$APP-chrome.log 2>&1
EOF
chmod 644 /etc/cron.d/$APP

echo "== PHP-FPM"
cat > /etc/php/8.3/fpm/pool.d/$APP.conf <<EOF
[$APP]
user = $USR
group = $USR
listen = $SOCK
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 4
pm.start_servers = 1
pm.min_spare_servers = 1
pm.max_spare_servers = 2
pm.max_requests = 500
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
php_admin_value[error_log] = /var/log/php8.3-fpm-$APP.log
php_admin_flag[log_errors] = on
php_admin_flag[display_errors] = off
EOF
# o grupo do utilizador precisa de ler os ficheiros (dono app-social, grupo www-data)
php-fpm8.3 -t
systemctl reload php8.3-fpm

echo "== Apache"
PORTAL_URL_APP=https://infra.nexus-solutions.pt:9443/redes-sociais
PORTAL=false
grep -qE '^PORTAL_LIGADO=(true|1)[[:space:]]*$' "$DIR/.env" && PORTAL=true

# Módulo do portal: o painel em /redes-sociais dentro do vhost HTTPS do infra.nexus-solutions.pt
# (sites-available/nexus-ops.conf, de outro projeto). Esse vhost só leva uma linha nossa, o IncludeOptional
# da pasta $SUITE; o resto está no ficheiro que este script gera lá. Só existe com PORTAL_LIGADO=true.
SUITE=/etc/apache2/nexus-suite
mkdir -p "$SUITE"
if [ "$PORTAL" = true ]; then
cat > "$SUITE/$APP.conf" <<EOF
# NEXUS Redes Sociais em /redes-sociais (módulo do portal, login do portal).
# Gerado por instalar-servidor.sh do Nexus-Redes-Sociais: alterações à mão perdem-se na próxima instalação.
# Incluído no vhost *:443 de sites-available/nexus-ops.conf.
Alias /redes-sociais $DIR/public
<Directory "$DIR/public">
    Options -Indexes +FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
    RewriteEngine On
    RewriteBase /redes-sociais
    RewriteRule ^$ index.php [L]
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
    <FilesMatch "\.php$">
        SetHandler "proxy:unix:$SOCK|fcgi://localhost"
    </FilesMatch>
    # como no portal: o painel não abre dentro de outros sites e o browser não adivinha o tipo dos ficheiros
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "same-origin"
</Directory>
# Na pasta onde a app escreve (imagens dos posts e da biblioteca) nunca se executa código.
<Directory "$DIR/public/imagens-posts">
    <FilesMatch "\\.(php|phtml|phar|pht|php[0-9])$">
        Require all denied
    </FilesMatch>
    RemoveHandler .php .phtml .phar
    Options -ExecCGI
</Directory>
<Directory "$DIR">
    Require all denied
</Directory>
EOF
else
    rm -f "$SUITE/$APP.conf"
fi

INFRA=/etc/apache2/sites-available/nexus-ops.conf
if [ "$PORTAL" = true ] && [ -f "$INFRA" ] && ! grep -qF "IncludeOptional $SUITE/" "$INFRA"; then
    # Uma só vez: a linha entra no vhost *:443, antes do ErrorLog dele. Fica uma cópia; se não der, volta atrás.
    cp -a "$INFRA" "$INFRA.antes-redes-sociais"
    awk -v pasta="$SUITE" '
        /^<VirtualHost \*:443>/ { em = 1 }
        em && !feito && /ErrorLog .*nexus-ops-ssl-error/ {
            print "    # Módulos da suite com ficheiro próprio (ex.: Redes Sociais, gerado pelo instalar-servidor.sh dele)"
            print "    IncludeOptional " pasta "/*.conf"
            print ""
            feito = 1
        }
        { print }' "$INFRA.antes-redes-sociais" > "$INFRA.novo"
    if grep -qF "IncludeOptional $SUITE/" "$INFRA.novo"; then
        cat "$INFRA.novo" > "$INFRA"
        apache2ctl configtest || { cat "$INFRA.antes-redes-sociais" > "$INFRA"; echo "AVISO: o Apache não aceitou; nexus-ops.conf reposto"; }
    else
        echo "AVISO: não encontrei onde pôr o IncludeOptional em $INFRA"
    fi
    rm -f "$INFRA.novo"
fi

if [ "$PORTAL" = true ]; then
# Com o portal ligado, o endereço antigo (rede interna) só encaminha para o módulo do portal.
cat > /etc/apache2/sites-available/$APP.conf <<EOF
# NEXUS Redes Sociais: o painel está agora em $PORTAL_URL_APP (módulo do portal).
# Este endereço antigo só encaminha. Gerado por instalar-servidor.sh: alterações à mão perdem-se.
Listen $PORT

<VirtualHost *:$PORT>
    Redirect 302 / $PORTAL_URL_APP/
    ErrorLog \${APACHE_LOG_DIR}/$APP-error.log
    CustomLog \${APACHE_LOG_DIR}/$APP-access.log combined
</VirtualHost>
EOF
else
cat > /etc/apache2/sites-available/$APP.conf <<EOF
# ============================================================
# NEXUS Redes Sociais (painel de aprovação) — só pelo IP do servidor, porta $PORT.
# Fora do infra.nexus-solutions.pt de propósito; o default-deny das portas 80/443
# (000-bloqueado.conf) não é tocado.
# Gerado por instalar-servidor.sh: alterações à mão perdem-se na próxima instalação.
# ============================================================
Listen $PORT

<VirtualHost *:$PORT>
    DocumentRoot $DIR/public

    <Directory "$DIR/public">
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
        RewriteEngine On
        RewriteCond %{HTTP:Authorization} .
        RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
        RewriteCond %{REQUEST_FILENAME} !-d
        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteRule ^ index.php [L]
        <FilesMatch "\.php$">
            SetHandler "proxy:unix:$SOCK|fcgi://localhost"
        </FilesMatch>
    </Directory>
    # Na pasta onde a app escreve (imagens dos posts e da biblioteca) nunca se executa código.
    <Directory "$DIR/public/imagens-posts">
        <FilesMatch "\\.(php|phtml|phar|pht|php[0-9])$">
            Require all denied
        </FilesMatch>
        RemoveHandler .php .phtml .phar
        Options -ExecCGI
    </Directory>
    # o resto do projeto (.env, código) nunca é servido; só a pasta pública
    <Directory "$DIR">
        Require all denied
    </Directory>

    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "same-origin"

    ErrorLog \${APACHE_LOG_DIR}/$APP-error.log
    CustomLog \${APACHE_LOG_DIR}/$APP-access.log combined
</VirtualHost>
EOF
fi
a2ensite -q $APP
apache2ctl configtest
systemctl reload apache2

if [ "$PORTAL" = true ]; then echo "== pronto: $PORTAL_URL_APP"; else echo "== pronto: http://$IP:$PORT"; fi
