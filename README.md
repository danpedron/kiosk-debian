# kiosk-debian

Distribuição Linux mínima, baseada em Debian, exclusiva para **modo kiosk**:
ao ligar, o equipamento entra direto no Chromium em tela cheia exibindo uma
URL configurável. No **tty1** fica um menu em modo texto para configurar a
URL, a rede e o sistema — sem precisar de ambiente gráfico.

Pensada para hardware antigo e fraco (ex.: netbook Atom N455, 2 GB de RAM)
virar painel fixo: dashboard, clima, câmeras, Home Assistant, página da loja.

## Como funciona

```
boot ──► systemd ──┬─► tty1: kiosk-menu   (menu texto de configuração)
                   └─► tty2: cage + Chromium --kiosk <URL>
```

- **tty2** roda o compositor Wayland mínimo [cage](https://github.com/cage-kiosk/cage)
  com o Chromium em modo `--kiosk`. Se o Chromium cair, o systemd reinicia.
- **tty1** roda o `kiosk-menu` (whiptail): trocar a URL, configurar Wi-Fi
  (NetworkManager/`nmcli`), reiniciar o navegador, atualizar o sistema,
  abrir um shell, desligar/reiniciar.
- A configuração vive em `/etc/kiosk/kiosk.conf` (URL, zoom, rotação,
  tempo de recarregamento, cursor visível ou não).
- Trocar de tela: `Ctrl+Alt+F1` (menu) ⇄ `Ctrl+Alt+F2` (painel).

## Por que Debian e não LFS

LFS daria uma imagem menor, mas cada atualização de segurança do Chromium
viraria recompilação manual — inviável num painel que fica ligado 24/7.
Com Debian (live-build) ganhamos: pacotes assinados, `apt upgrade` para o
Chromium, drivers de vídeo/Wi-Fi prontos e build reproduzível da ISO.

## Gerar a imagem

Pré-requisitos (numa máquina Debian/Ubuntu): `live-build`, `sudo`.

```bash
cd build
sudo ./build.sh
# gera kiosk-debian-amd64.iso
```

Grave a ISO num pendrive (`dd` ou Ventoy), inicie o netbook por ele e,
no menu do tty1, escolha **Instalar no disco** — ou use direto do pendrive
com persistência.

## Configuração

`/etc/kiosk/kiosk.conf`:

```ini
URL="https://example.org/painel"
ZOOM="1.0"
ROTACAO="normal"          # normal | 90 | 180 | 270
RECARREGAR_SEGUNDOS="0"   # 0 = nunca; >0 recarrega a página periodicamente
MOSTRAR_CURSOR="nao"
ESPERAR_REDE="sim"        # aguarda rede antes de abrir o navegador
```

O menu do tty1 edita esse arquivo; também dá para editar via SSH
(o serviço SSH vem ativo, usuário `kiosk`).

## Estrutura do repositório

```
build/build.sh                  # monta a ISO com live-build
config/package-lists/           # pacotes incluídos na imagem
rootfs/                         # arquivos copiados para dentro da imagem
  etc/kiosk/kiosk.conf          # configuração do painel
  etc/systemd/system/           # serviços do navegador e do menu
  usr/local/bin/kiosk-browser   # sobe cage + Chromium
  usr/local/bin/kiosk-menu      # menu texto do tty1
docs/arquitetura.md             # decisões e detalhes
```

## Estado

Projeto em construção: estrutura, serviços e menu prontos; build da ISO e
instalador em disco são os próximos passos. Veja `docs/arquitetura.md`.

## Licença

MIT
