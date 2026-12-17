---
title: Getting started
description: Install the ESC/POS Printer Server on Windows, Linux or macOS, and run the WebSocket and HTTP services.
section: Guide
eyebrow: First run
---

## Requirements

- PHP >= 8.3 with the `sockets`, `intl`, and `openssl` extensions.

## Install

### Linux / macOS

```bash
curl -fsSL https://raw.githubusercontent.com/darkterminal/escpos-printer-server/main/scripts/install.sh | bash
cd ~/.local/share/escpos-printer-server
./eps
```

On Linux/macOS, the default command runs both services in one process:

- Web UI: `http://localhost:1100`
- WebSocket: `ws://localhost:1945`

### Windows

1. Download the `eps-windows-bundle` archive from the [Release Page](https://github.com/darkterminal/escpos-printer-server/releases).
2. Extract it somewhere on your system.
3. Run `eps-install.bat` (as Administrator) to install and start the `EPS-WS` and `EPS-HTTP` services via NSSM.
4. Need to uninstall? Run `eps-uninstall.bat`.

After installing via `eps-install.bat`, the Windows services run the server and expose the same surface as the Linux/macOS bundle:

- Web GUI: `http://localhost:1100`
- WebSocket: `ws://localhost:1945`

**Manual run (Windows):** Workerman on Windows cannot run multiple workers in one process. The recommended path is `eps-install.bat` (two services). If you run manually, use split roles in separate terminals:

```powershell
.\php\php.exe .\eps.phar --role ws start
.\php\php.exe .\eps.phar --role http start
```

Running `.\php\php.exe .\eps.phar start` on Windows will auto-start the HTTP role as a separate background process and run WebSocket in the foreground.

## Update / Upgrade

Re-run the same install command. The installer stops a running instance (if any), replaces the installation directory, and restores the existing `config/printer-settings.json` when present.

```bash
curl -fsSL https://raw.githubusercontent.com/darkterminal/escpos-printer-server/main/scripts/install.sh | bash
cd ~/.local/share/escpos-printer-server
./eps
```

## Timezone (Printed At)

Before starting the server after installation, set `EPS_TIMEZONE` if the host PHP timezone is not correct. `Printed At` on receipts uses the server timezone.

```bash
export EPS_TIMEZONE=Asia/Jakarta
./eps
```

On Windows PowerShell:

```powershell
$env:EPS_TIMEZONE = "Asia/Jakarta"
.\php\php.exe .\eps.phar --role ws start
```

If `EPS_TIMEZONE` is not set, the server will print a warning and use the current PHP timezone.

## Run

```bash
./eps
```

This starts both the Web UI (`http://localhost:1100`) and the WebSocket server (`ws://localhost:1945`) together.

Optional role-specific modes (useful for service managers or Windows-style split processes):

```bash
./eps --role ws     # WebSocket only
./eps --role http   # Web UI/HTTP only
```

You can override host/ports with CLI args or environment variables:

```bash
EPS_HOST=0.0.0.0 EPS_WS_PORT=1945 EPS_HTTP_PORT=1100 ./eps
# or
./eps --host 0.0.0.0 --port 1945 --http-port 1100
```

If a configured port is already in use, EPS will increment that port until an available one is found and print the selected port.

> The Linux/macOS bundle includes a bash `eps` launcher that runs `eps.phar`. From a source checkout, use `./eps` (or `php eps`) with the same options.

## Next steps

* 👉 [Authentication](authentication.md)
* 👉 [WebSocket protocol](websocket-protocol.md)
