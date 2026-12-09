# Segurança — Prime Life Support Desk

Documento do que o aplicativo já aplica e do que depende de infraestrutura (você).

## O que o código faz

### Sessão da equipe
- Cookie `pls_session` com `HttpOnly` e `SameSite=Lax`.
- `Secure` ativo somente quando a requisição é HTTPS (inclui `X-Forwarded-Proto`) **ou** quando `SESSION_SECURE=true` no `.env`. Em HTTP local (Laragon) use `SESSION_SECURE=auto` (padrão) ou `false`.
- ID regenerado no login; expiração por inatividade (`SESSION_LIFETIME`); logout destrói a sessão e limpa o cookie (POST + CSRF).

### Login da equipe
- Senhas com `password_hash` (Argon2id quando disponível, senão bcrypt) e rehash no próximo login se o algoritmo mudar.
- Limite de tentativas por e-mail e por IP via `App\Core\RateLimiter` (`rate_limits`) + atraso progressivo entre falhas.
- Mensagem de erro genérica (`auth.error.invalid`) — não distingue usuário inexistente, senha errada ou rate limit.
- “Esqueci minha senha”: token de uso único, só hash no banco, validade curta (`PASSWORD_RESET_TTL`, padrão 30 min). O token nunca é gravado em log.
- Contas cuja senha ainda é a padrão inicial de seed (valor só em fixture/ambiente, nunca na documentação) recebem `must_change_password=1` e são obrigadas a trocar antes de usar o painel.

### CSRF e escape
- Todo formulário POST envia `_csrf`; o servidor rejeita POST sem token válido.
- Saída nas views via `e()` / `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.

### Upload e anexos
- Validação por conteúdo (`finfo`), allowlist JPG/PNG/GIF/WEBP/PDF, máx. 5 arquivos e 5 MB.
- Rejeita `.php`, extensão dupla e nomes perigosos.
- Nome aleatório; gravação em `storage/private/attachments` (fora de `public/`).
- Download só por `/?route=file/download` com checagem de permissão; headers `Content-Disposition` e `X-Content-Type-Options: nosniff`.
- Anexos legados em `public/uploads` foram migrados na migration `202612062100_security_hardening`.

### Headers HTTP (aplicação)
- `Content-Security-Policy` compatível com assets atuais (self, Tailwind CDN, Google Fonts).
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin` (na rota de token de acompanhamento: `no-referrer`)
- `X-Content-Type-Options: nosniff`

### Painel
- Link “Login” removido do menu público.
- “Acesso da equipe” discreto no rodapé.
- Home pública sem card do painel.

### Auditoria
- Tabela `audit_log`: login, falha de login, mudança de status, atribuição, emissão de RMA, criação/atualização de usuário (inclui papel). Sem senhas nem tokens.

### RateLimiter reutilizável
- `App\Core\RateLimiter` + tabela `rate_limits` (chave + janela). Usado no login e na recuperação de senha; disponível para prompts seguintes.

### Acompanhamento público
- O cliente externo não tem conta nem senha. O acompanhamento é por link mágico (30 minutos, uso único) depois da confirmação do e-mail. Protocolo e e-mail digitados não abrem o chamado; a resposta é a mesma quando o e-mail não existe.
- Convites já enviados continuam válidos até expirar. O token sai da URL ao virar sessão (`Referrer-Policy: no-referrer`).
- Chamado `unverified` não entra nas listas da equipe. A purga horária apaga os que passaram de `access.purge_hours` (padrão 48), inclusive anexos, e grava só contagens:

```
0 * * * * cd /var/www/prime-support/current && php scripts/purge_unverified.php >> storage/logs/purge_unverified.log 2>&1
```

## O que VOCÊ precisa fazer na infraestrutura

Não execute estes passos a partir deste repositório/agente — são operações no servidor/DNS/rede:

1. **Domínio próprio** apontando para o host (ex.: `suporte.…`).
2. **Certificado TLS** (Let’s Encrypt ou equivalente) e renovação automática.
3. **Redirecionamento 80 → 443** no proxy/web server.
4. **HSTS** no proxy (`Strict-Transport-Security`) após HTTPS estável.
5. Em produção, `SESSION_SECURE=true` (ou `auto` atrás de proxy que envia `X-Forwarded-Proto`).
6. **Bloquear acesso direto por IP** (vhost só pelo nome; IP → 404) se desejado.
7. **Firewall**: expor só 80/443 (e SSH/VPN administrativa).
8. **Backup externo** periódico do MySQL e de `storage/` (uploads privados, logs), com teste de restore.
9. Document root do web server = `public/` apenas; `.env` fora do document root.
10. `APP_DEBUG=false` e `APP_ENV=production` em produção.
11. Restrição opcional do painel por IP/VPN no proxy (além da autenticação da aplicação).

## Como testar (local)

```bash
php scripts/migrate.php up
php tests/test_security_hardening.php
php tests/test_phase1_security.php
```

## Como reverter (código/schema)

```bash
php scripts/migrate.php down
```

A migration `202612062100_security_hardening` remove `audit_log`, `rate_limits` e a coluna `must_change_password`. Arquivos já migrados para `storage/private/attachments` **não** voltam automaticamente para `public/uploads`.
