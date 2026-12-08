# E-mail — Prime Life Support Desk

Configuração SMTP/Brevo, modo de homologação, fila e autenticação de domínio (SPF/DKIM/DMARC).

## Drivers (`MAIL_DRIVER`)

| Valor | Uso |
|---|---|
| `brevo` | **Padrão.** API HTTP Brevo (`MAIL_PASSWORD` = API key). Mantém ambientes já configurados. |
| `smtp` | SMTP autenticado com TLS/STARTTLS (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`). |
| `log` | Só grava em `storage/mail_log` (útil em CI/local). |

Variáveis em `.env` (veja `.env.example`):

```env
MAIL_DRIVER=smtp
MAIL_HOST=smtp.seudominio.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=support@seudominio.com
MAIL_PASSWORD=********
MAIL_FROM_ADDRESS=support@seudominio.com
MAIL_FROM_NAME="Prime Life Science Support"
MAIL_REPLY_TO=support@seudominio.com
```

Para Brevo:

```env
MAIL_DRIVER=brevo
MAIL_PASSWORD=xkeysib-...
MAIL_FROM_ADDRESS=support@seudominio.com
```

## Homologação

- Ative em **Admin → Notificações** (grava em `settings`, com fallback legado em `app_settings`).
- Com homologação ativa, **nenhum** e-mail sai para clientes reais: cada destinatário real gera **um** item na fila, entregue à lista de teste, com assunto `[TESTE]` e aviso no corpo.
- A lista de teste **não** fica no código nem na documentação; na tela aparece mascarada.

## Fila e processamento automático

```bash
php scripts/process_notifications.php
php scripts/process_notifications.php 50
```

### Cron

```
*/5 * * * * cd /var/www/prime-support/current && php scripts/process_notifications.php >> storage/logs/notifications.log 2>&1
```

### systemd timer (exemplo)

`/etc/systemd/system/prime-notifications.service`:

```ini
[Unit]
Description=Prime Support notification outbox
After=network.target mysql.service

[Service]
Type=oneshot
WorkingDirectory=/var/www/prime-support/current
ExecStart=/usr/bin/php scripts/process_notifications.php
User=www-data
```

`/etc/systemd/system/prime-notifications.timer`:

```ini
[Unit]
Description=Run Prime notification queue every 5 minutes

[Timer]
OnBootSec=2min
OnUnitActiveSec=5min
Unit=prime-notifications.service

[Install]
WantedBy=timers.target
```

```bash
sudo systemctl enable --now prime-notifications.timer
```

O botão **Processar fila agora** no painel permanece disponível.

## SPF / DKIM / DMARC (no DNS do domínio)

Faça no provedor DNS (não no código):

1. **SPF** — TXT em `@` (ou no subdomínio de envio), incluindo o provedor SMTP/Brevo, por exemplo:
   - SMTP próprio: `v=spf1 mx a:smtp.seudominio.com -all`
   - Brevo: inclua o mecanismo indicado no painel Brevo (`include:spf.brevo.com` ou equivalente).
2. **DKIM** — publique o registro CNAME/TXT gerado pelo provedor (Brevo/SMTP) para assinar as mensagens.
3. **DMARC** — TXT em `_dmarc`:
   - Início: `v=DMARC1; p=none; rua=mailto:dmarc@seudominio.com; adkim=s; aspf=s`
   - Depois de validar entrega: `p=quarantine` ou `p=reject`.

## Teste de entrega (checklist)

1. Configure `MAIL_DRIVER=smtp` (ou `brevo`) e reinicie o PHP-FPM/Laragon se necessário.
2. Em homologação, cadastre **só** caixas de teste na lista e ative o modo.
3. Dispare um evento (ex.: abrir chamado de teste ou “Processar fila agora”).
4. Confirme: assunto com `[TESTE]`, corpo com destinatário original, **nenhum** envio a cliente real.
5. Desligue a homologação só em produção e envie um e-mail real para uma caixa sua.
6. Em [mxtoolbox](https://mxtoolbox.com/) ou equivalente, valide SPF/DKIM/DMARC do domínio remetente.
7. Confira a pasta spam; se cair em spam, ajuste alinhamento SPF/DKIM e o `From`/`MAIL_FROM_ADDRESS` no mesmo domínio autenticado.

## Segurança

- Tokens e códigos de acesso **não** aparecem no histórico da fila nem nos logs de texto (`redact_secrets` / corpo redigido).
- Não grave o corpo completo de e-mails com dados pessoais em logs de aplicação.
