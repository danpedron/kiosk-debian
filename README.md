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
- **tty1** roda o `kiosk-menu` (whiptail), sem login: é a tela de setup
  do aparelho (ver [Menu do tty1](#menu-do-tty1)).
- Trocar de tela: `Ctrl+Alt+F1` (menu) ⇄ `Ctrl+Alt+F2` (painel).
- O sistema roda de um **squashfs somente-leitura** com overlay em RAM,
  tanto no pendrive quanto instalado. Só a partição de dados é gravável.

## Instalação

1. Baixe a ISO da [última release](../../releases/latest) e grave num
   pendrive (`dd` ou Ventoy).
2. Inicie o equipamento pelo pendrive. Ele já sobe como painel.
3. `Ctrl+Alt+F1` → **Instalar no disco local** → escolha o disco e
   confirme (o disco é apagado).
4. Remova o pendrive e reinicie: o painel sobe do disco.

### Layout do disco instalado (GPT)

| Partição | Tamanho | Conteúdo |
|---|---|---|
| `bios_grub` | 1 MiB | boot BIOS (netbooks antigos) |
| `KIOSK-BOOT` (ESP, FAT32) | 512 MiB | GRUB (BIOS + UEFI) e kernel/initrd dos slots A e B (`/slots/a`, `/slots/b`) |
| `KIOSK-DATA` (ext4) | restante | squashfs dos slots (`/slots/a/live`, `/slots/b/live`), configurações, Wi-Fi, chaves SSH |

O GRUB tem duas entradas, **slot A** e **slot B** (timeout de 3 s). O
sistema ativo é um deles; o outro é a reserva para atualização/rollback.

### Partição de dados (`KIOSK-DATA`, montada em `/data`)

```
/data/
├── kiosk/kiosk.conf        # configuração do painel (persistente)
├── nm-connections/         # conexões do NetworkManager (Wi-Fi salvo)
├── ssh/                    # chaves SSH do equipamento
├── slots/a/live/filesystem.squashfs
├── slots/b/live/filesystem.squashfs
├── slot-atual              # "a" ou "b"
└── versao                  # ex.: v0.2.0
```

No boot, o serviço `kiosk-data` monta a partição e liga esses itens ao
sistema por bind mount. Rodando do pendrive (sem a partição), `/data` é
um tmpfs: nada persiste entre boots.

## Configuração — todos os parâmetros

Arquivo: **`/etc/kiosk/kiosk.conf`** (no sistema instalado, é o mesmo
arquivo de `/data/kiosk/kiosk.conf`). Formato `CHAVE="valor"`, uma por
linha. Depois de editar manualmente, aplique com
`systemctl restart kiosk-browser` (o menu do tty1 já faz isso).

| Parâmetro | Padrão | Valores | Descrição |
|---|---|---|---|
| `URL` | `https://example.org/painel` | qualquer URL | Página exibida em tela cheia no painel |
| `ZOOM` | `1.0` | número decimal | Zoom da página (`1.0` = 100%, `1.5` = 150%, `0.8` = 80%) |
| `ROTACAO` | `normal` | `normal`, `90`, `180`, `270` | Rotação da tela, em graus (painel montado na vertical etc.) |
| `RECARREGAR_SEGUNDOS` | `0` | inteiro ≥ 0 | Recarrega a página a cada N segundos (watchdog de dashboard que trava). `0` = nunca |
| `MOSTRAR_CURSOR` | `nao` | `sim`, `nao` | Mostra o cursor do mouse no painel. Com `nao`, ele some após 1 s parado |
| `ESPERAR_REDE` | `sim` | `sim`, `nao` | Aguarda a rede subir (até 60 s) antes de abrir o navegador, para o painel não abrir em página de erro |
| `MODO_GRAFICO` | `xorg` | `xorg`, `wayland` | `xorg` é o padrão confiável em hardware antigo (troca de VT com Ctrl+Alt+F1/F2 funciona); `wayland` usa o compositor cage e cai para Xorg se sair rápido demais (tela preta em vídeo antigo) |
| `ATUALIZAR_AUTO` | `sim` | `sim`, `nao` | Liga/desliga a [atualização automática](#atualização-automática-slots-ab) diária |
| `SALVAR_REMOTO` | `sim` | `sim`, `nao` | Liga/desliga o [salvamento remoto das configurações](#configurações-no-servidor-remoto) |
| `URL_REMOTA` | `https://tech7.pedron.com.br/kiosk-debian/remote_saveconfig.php` | qualquer URL | Endpoint que recebe o POST com as configurações |
| `PROXY` | *(vazio)* | `http://usuario:senha@host:porta` | Proxy HTTP/HTTPS para atualização A/B, salvamento remoto e navegador do painel (redes que só saem via proxy, ex.: prefeitura). No POST remoto a linha vai mascarada (`PROXY="***"`) |

Exemplo completo:

```ini
URL="https://homeassistant.local:8123/lovelace/painel"
ZOOM="1.25"
ROTACAO="normal"
RECARREGAR_SEGUNDOS="3600"
MOSTRAR_CURSOR="nao"
ESPERAR_REDE="sim"
MODO_GRAFICO="xorg"
ATUALIZAR_AUTO="sim"
SALVAR_REMOTO="sim"
URL_REMOTA="https://tech7.pedron.com.br/kiosk-debian/remote_saveconfig.php"
PROXY=""
```

A versão do sistema fica em `/etc/kiosk/versao` (ex.: `v0.2.0`) e, no
sistema instalado, também em `/data/versao` — é ela que a atualização
automática compara com a última release.

## Menu do tty1

`Ctrl+Alt+F1` abre o menu (sem login; `Ctrl+Alt+F2` volta ao painel):

| Opção | O que faz |
|---|---|
| Configurar URL do painel | Edita `URL` e reinicia o navegador |
| Configurar zoom | Edita `ZOOM` e reinicia o navegador |
| Configurar rede (Wi-Fi/cabo) | Abre o `nmtui` (NetworkManager em modo texto); a conexão salva persiste na partição de dados |
| Reiniciar o navegador | `systemctl restart kiosk-browser` |
| Status do equipamento | URL atual, IP, estado do navegador e uptime |
| Atualizar o sistema (apt) | `apt update && apt upgrade` na sessão atual (não persiste no squashfs; para atualizar de verdade, use a atualização A/B) |
| Shell de emergência | Shell root para diagnóstico (`exit` volta ao menu) |
| Instalar no disco local | Roda o instalador (apaga o disco escolhido) |
| Atualizar o sistema agora (slots A/B) | Força a verificação de atualização sem esperar o horário |
| Reiniciar o equipamento | `systemctl reboot` |
| Desligar o equipamento | `systemctl poweroff` |
| Configurar proxy | Grava `PROXY` no `kiosk.conf` (vazio = sem proxy) |

## Atualização automática (slots A/B)

Com `ATUALIZAR_AUTO="sim"` (padrão), todo dia às **04:00** (com até
30 min de atraso aleatório, timer `kiosk-update.timer`) o painel:

1. Consulta a última release deste repositório no GitHub.
2. Se a versão for nova, baixa `filesystem.squashfs`, `vmlinuz`,
   `initrd.img` e `sha256sums.txt` para o **slot inativo**.
3. Confere o sha256 de todos os arquivos. Se algo falhar, nada muda.
4. Troca a entrada padrão do GRUB para o slot novo, registra a versão
   em `/data/versao` e reinicia.

O slot anterior fica intacto como reserva: se o novo não subir, escolha
a outra entrada no menu do GRUB (timeout de 3 s no boot).
Configurações, Wi-Fi e chaves SSH ficam na partição de dados e não são
tocados pela atualização. No pendrive (sem instalação), a atualização
automática não roda.

## Configurações no servidor remoto

Além da partição de dados, as configurações podem ficar salvas num
servidor remoto — útil para inventário dos painéis e para recuperar a
configuração se um disco morrer. Com `SALVAR_REMOTO="sim"` (padrão), o
painel faz **POST JSON** para `URL_REMOTA` no boot, 1x ao dia e logo
após qualquer alteração pelo menu do tty1:

```json
{
  "id": "<uuid único da instalação>",
  "hostname": "<nome do equipamento>",
  "versao": "v0.2.0",
  "slot": "a",
  "url": "<URL do painel>",
  "config": "<conteúdo integral do kiosk.conf>"
}
```

O `id` é gerado na instalação/primeiro boot, fica em `/data/kiosk/id`
e é estável entre atualizações A/B — é ele que identifica cada painel
no servidor. Falha de rede ou do servidor não afeta o painel.

## Pendrive não aparece no boot (BIOS antigo)

BIOS de netbooks antigos ignoram pendrive cuja partição de boot tem
tipo `0` (Vazia), padrão da ISO híbrida do live-build. O `build.sh`
corrige isso na ISO gerada, mudando o tipo da partição 1 para `0c`
(FAT32 LBA). Num pendrive já gravado, o conserto manual é:

```bash
printf 't\n1\n0c\nw\n' | sudo fdisk /dev/sdX
```

## Splash de boot

O boot mostra uma tela do Plymouth com a identidade do projeto —
logo **TECH7**, "kiosk-debian" e **por @danpedron** — e barra de
progresso, em vez das mensagens do kernel. O mesmo logo substitui o
capacete padrão do live-build no menu de boot (isolinux/GRUB).
Tema em `rootfs/usr/share/plymouth/themes/kiosk/` e imagens do menu em
`config/bootloaders/*/splash.png`; logo original em `docs/tech7-logo.png`.

## Hora certa (NTP)

O relógio sincroniza com os servidores do NTP.br via
`systemd-timesyncd` (`/etc/systemd/timesyncd.conf.d/kiosk.conf`):

```ini
[Time]
NTP=a.ntp.br b.ntp.br
FallbackNTP=pool.ntp.br
```

Conferir com `timedatectl status` (campo *System clock synchronized*).

## Acesso remoto (SSH)

O serviço SSH vem ativo. Usuário: **`kiosk`**. As chaves do equipamento
ficam em `/data/ssh` e são as mesmas a cada boot (sem aviso de
"host key changed" depois de reiniciar ou atualizar).

## Serviços systemd

| Serviço | Função |
|---|---|
| `kiosk-browser.service` | tty2: cage/Xorg + Chromium em tela cheia (`Restart=always`) |
| `kiosk-menu.service` | tty1: menu texto de configuração (`Restart=always`) |
| `kiosk-data.service` | Monta `KIOSK-DATA` em `/data` e liga configuração/rede/SSH |
| `kiosk-update.service` + `.timer` | Atualização automática A/B diária às 04:00 |
| `systemd-timesyncd.service` | Sincroniza a hora com `a.ntp.br` e `b.ntp.br` |
| `kiosk-remote-save.service` + `.timer` | Salva as configurações no servidor remoto (boot + diário) |

Comandos úteis: `systemctl status kiosk-browser`,
`journalctl -u kiosk-browser -f`, `systemctl restart kiosk-browser`.
O journald tem teto de 100 MiB para não encher o disco.

## Gerar a imagem

Pré-requisitos (numa máquina Debian/Ubuntu): `live-build`, `sudo` e
espaço em disco **com permissão de execução** (o debootstrap recusa
montagem `noexec`).

```bash
cd build
sudo ./build.sh
```

Saídas:

- `kiosk-debian-amd64.iso` — imagem híbrida BIOS/UEFI para pendrive
- `release/` — artefatos da atualização automática:
  `filesystem.squashfs`, `vmlinuz`, `initrd.img`, `sha256sums.txt`

Para publicar uma versão: crie a release no GitHub com a tag da versão
(ex.: `v0.2.0`, a mesma de `rootfs/etc/kiosk/versao`) e anexe a ISO e os
quatro artefatos de `release/`. Os painéis instalados se atualizam
sozinhos a partir dela.

## Por que Debian e não LFS

LFS daria uma imagem menor, mas cada atualização de segurança do Chromium
viraria recompilação manual — inviável num painel que fica ligado 24/7.
Com Debian (live-build) ganhamos: pacotes assinados, drivers de
vídeo/Wi-Fi prontos e build reproduzível da ISO.

## Estrutura do repositório

```
build/build.sh                  # monta a ISO + artefatos de atualização
config/package-lists/           # pacotes incluídos na imagem
rootfs/                         # arquivos copiados para dentro da imagem
  etc/kiosk/kiosk.conf          # configuração do painel (parâmetros acima)
  etc/kiosk/versao              # versão do sistema
  etc/systemd/system/           # serviços do painel, menu, dados e update
  usr/local/bin/kiosk-browser   # sobe cage/Xorg + Chromium
  usr/local/bin/kiosk-menu      # menu texto do tty1
  usr/local/bin/kiosk-install   # instalador no disco local
  usr/local/bin/kiosk-data-setup# monta a partição de dados
  usr/local/bin/kiosk-update    # atualização automática A/B
  usr/local/bin/kiosk-remote-save # POST das configurações ao servidor remoto
docs/arquitetura.md             # decisões e detalhes
```

## Estado

v0.2.0: ISO com instalador, sistema squashfs somente-leitura, partição
de dados e atualização automática A/B. Veja `docs/arquitetura.md`.

## Licença

MIT

O lado do servidor está em `server/remote_saveconfig.php` (publicado no
tech7 em 14/12/2026; dados em `/var/lib/kiosk-debian-data`, fora do
webroot, pastas 0700/arquivos 0600, sem autenticação por enquanto, mas exige o User-Agent próprio do painel (`kiosk-debian-painel/1.0`) como mitigação contra scanner — quem viu o fonte sabe, não é autenticação).

Build no pedronoliveira: usar `/mnt/dados2/@temp/kiosk-build` como pasta
de trabalho (o `/` tem pouco espaço). Como o `/mnt/dados2` é montado
`noexec`, antes do build fazer bind mount com exec:

```bash
mkdir -p /root/kiosk-build
mount --bind /mnt/dados2/@temp/kiosk-build /root/kiosk-build
mount -o remount,exec,dev,suid,bind /root/kiosk-build
```
