# Arquitetura

## Objetivo

Um equipamento velho (netbook Atom, mini-PC, thin client) vira um painel
dedicado: ligou, abriu o navegador em tela cheia numa URL. Nada de desktop,
nada de login gráfico, nada de atualização quebrando o painel.

## Decisões

### Debian (live-build) em vez de LFS
- Chromium é o componente crítico e o que mais recebe correções de
  segurança; no Debian ele vem pronto e atualizável via `apt`.
- live-build gera ISO híbrida (pendrive) com o nosso `rootfs/` por cima.
- LFS só faria sentido se o tamanho da imagem fosse o problema — não é.

### Wayland mínimo (cage) em vez de Xorg
- `cage` é um compositor feito para kiosk: uma única janela, tela cheia,
  sem gerenciador de janelas para configurar ou quebrar.
- Chromium roda nativo em Wayland (`--ozone-platform=wayland`).
- Em hardware muito antigo sem suporte a Wayland, o fallback é Xorg +
  `xinit` (previsto no `kiosk-browser` via `MODO_GRAFICO=xorg`).

### Dois TTYs, dois papéis
- **tty1 — configuração**: `kiosk-menu` (whiptail) em loop, sem login.
  É a "tela de setup" do aparelho: URL, rede, brilho, atualização,
  instalação no disco, shell de emergência.
- **tty2 — painel**: serviço `kiosk-browser` com `Restart=always`.
  O usuário final só vê o painel; `Ctrl+Alt+F1` é o caminho do técnico.

### Configuração única e simples
`/etc/kiosk/kiosk.conf` em formato `CHAVE=valor`, lido pelos scripts.
O menu edita o arquivo e reinicia o serviço do navegador. Sem banco de
dados, sem JSON, editável por SSH com qualquer editor.

### Robustez para 24/7
- `Restart=always` no navegador e no menu.
- Watchdog opcional: recarregar a página a cada N segundos
  (`RECARREGAR_SEGUNDOS`) para dashboards que travam.
- Tela nunca apaga (`consoleblank=0`, sem DPMS no cage), cursor oculto
  por padrão.
- zram para os 2 GB de RAM respirarem com o Chromium.
- Logs em journald com limite de tamanho (não encher o disco).

## Pacotes principais

`chromium`, `cage`, `network-manager`, `whiptail`, `openssh-server`,
`firmware-linux-free` + firmwares de Wi-Fi comuns, `zram-tools`,
`ca-certificates`, `fonts-dejavu-core`, `locales`.

## Próximos passos

1. Teste no netbook Atom N455 (vídeo GMA 3150: confirmar cage/Wayland;
   se falhar, ativar o fallback Xorg).
2. Rollback automático se o slot novo não completar o boot.
3. Suporte a múltiplas URLs em rodízio (slideshow de painéis).


## Instalação e atualização (v0.2.0)

- `kiosk-install` (menu do tty1): particiona GPT (bios_grub + ESP +
  KIOSK-DATA), copia squashfs/kernel para o slot A, instala GRUB
  BIOS+UEFI com entradas A/B.
- `kiosk-data-setup`: monta KIOSK-DATA em `/data` e liga por bind a
  configuração, as conexões do NetworkManager e as chaves SSH.
  Sem a partição (pendrive), usa tmpfs — nada persiste.
- `kiosk-update` + timer 04:00: baixa `filesystem.squashfs`,
  `vmlinuz`, `initrd.img` e `sha256sums.txt` da última release do
  GitHub para o slot inativo, verifica, troca o padrão do GRUB e
  reinicia. O build gera esses artefatos em `release/`.
