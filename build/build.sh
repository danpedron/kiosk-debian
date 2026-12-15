#!/bin/sh
# build.sh — gera a ISO do kiosk-debian com live-build.
# Uso: sudo ./build.sh   (numa máquina Debian/Ubuntu com live-build)
set -eu

cd "$(dirname "$0")/.."
RAIZ=$(pwd)
TRABALHO="$RAIZ/build/work"

command -v lb >/dev/null 2>&1 || {
    echo "live-build não encontrado: apt install live-build" >&2; exit 1; }
[ "$(id -u)" = "0" ] || { echo "rode com sudo" >&2; exit 1; }

rm -rf "$TRABALHO"; mkdir -p "$TRABALHO"
cd "$TRABALHO"

lb config \
    --distribution trixie --archive-areas "main contrib non-free-firmware" \
    --architectures amd64 \
    --binary-images iso-hybrid \
    --bootappend-live "boot=live components consoleblank=0 quiet splash" \
    --debian-installer none \
    --memtest none

# Pacotes do painel
mkdir -p config/package-lists
cp "$RAIZ/config/package-lists/kiosk.list.chroot" config/package-lists/

# Nosso rootfs por cima da imagem
mkdir -p config/includes.chroot
cp -a "$RAIZ/rootfs/." config/includes.chroot/
cp -a "$RAIZ/config/bootloaders" config/
mkdir -p config/hooks/normal
cp "$RAIZ/config/hooks/normal/0990-splash-boot.hook.binary" config/hooks/normal/
chmod +x config/hooks/normal/0990-splash-boot.hook.binary
chmod +x config/includes.chroot/usr/local/bin/kiosk-*

# Hook: usuário kiosk, serviços ativos, sem getty nos tty1/tty2
mkdir -p config/hooks/normal
cat > config/hooks/normal/0100-kiosk.hook.chroot <<'HOOK'
#!/bin/sh
set -e
id kiosk >/dev/null 2>&1 || useradd -m -u 1000 -s /bin/bash kiosk
usermod -aG video,input,render kiosk || true
systemctl enable kiosk-browser.service kiosk-menu.service kiosk-data.service
systemctl enable kiosk-update.timer kiosk-remote-save.timer
systemctl enable NetworkManager.service ssh.service systemd-timesyncd.service
systemctl mask getty@tty1.service getty@tty2.service || true
# Sem getty nos demais TTYs: o live-config tenta autologin do usuário
# "user" e fica em loop de "Authentication failure" (Alt+F3 no Atom)
systemctl mask getty@tty3.service getty@tty4.service getty@tty5.service getty@tty6.service || true
# Splash de boot com a identidade do projeto
plymouth-set-default-theme kiosk || true
# journald com teto (painel 24/7 não enche o disco)
mkdir -p /etc/systemd/journald.conf.d
printf '[Journal]\nSystemMaxUse=100M\n' > /etc/systemd/journald.conf.d/kiosk.conf
HOOK
chmod +x config/hooks/normal/0100-kiosk.hook.chroot

lb build

mv live-image-amd64.hybrid.iso "$RAIZ/kiosk-debian-amd64.iso"
# BIOS antigos de netbook ignoram pendrive cuja partição de boot tem
# tipo 0 (Vazia), padrão da ISO híbrida. Muda para 0c (FAT32 LBA):
# sem isso o pendrive nem aparece nas opções de boot (testado no Atom).
printf 't\n1\n0c\nw\n' | fdisk "$RAIZ/kiosk-debian-amd64.iso" >/dev/null 2>&1 || true
# Artefatos da atualização automática (slots A/B): squashfs + kernel
mkdir -p "$RAIZ/release"
cp binary/live/filesystem.squashfs binary/live/vmlinuz binary/live/initrd.img "$RAIZ/release/"
( cd "$RAIZ/release" && sha256sum filesystem.squashfs vmlinuz initrd.img > sha256sums.txt )
echo "ISO gerada: $RAIZ/kiosk-debian-amd64.iso"
echo "Artefatos de atualização em: $RAIZ/release/"
