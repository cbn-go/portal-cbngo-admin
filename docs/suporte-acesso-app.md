# Guia Rápido de Suporte — Acesso, Sessões e Passkeys no App CBN-GO

Referência operacional para secretaria e suporte técnico (issue [#181](https://github.com/cbn-go/portal-cbngo-admin/issues/181), épico [#162](https://github.com/cbn-go/portal-cbngo-admin/issues/162)).

---

## 1. Esqueci minha senha / Redefinir acesso

1. Oriente o usuário a acessar **`/admin/password-reset/request`** no portal web com o e-mail cadastrado.
2. O link de redefinição redireciona automaticamente para o painel correto do papel do usuário.
3. **Atenção:** contas desativadas (`is_active = false`) **não** recebem e-mail de redefinição. Confirme antes se a conta está ativa no cadastro de Usuários do Filament (`/admin/users`).
4. **Primeiro acesso (ministros com CPF sem senha):** use o fluxo **"Meu primeiro acesso"** na tela de login do portal web (`/admin/login`) informando CPF + e-mail da ficha.

---

## 2. Bloquear ou reativar uma conta imediatamente

1. No painel `/admin/users`, altere **Ativo (`is_active`)** para desligado e salve.
2. **Efeito imediato no App CBN-GO:** qualquer token Sanctum já emitido passa a receber `403` (`code: "account_inactive"`). O app limpa o token local e redireciona o usuário para `/login` exibindo a mensagem de conta desativada.
3. Para revogar também todos os tokens no banco (higiene em caso de comprometimento):
   ```bash
   php artisan tinker --execute="App\Models\User::where('email', 'usuario@cbngo.org.br')->first()?->tokens()->delete();"
   ```

---

## 3. Revogar dispositivos / sessões suspeitas

- **Autoatendimento (pelo usuário):** no App Web (`/passkeys`) ou Mobile (`Passkeys e dispositivos`), seção **Dispositivos conectados**, clicar em **Encerrar** no dispositivo desejado ou **Encerrar outros dispositivos**.
- **Pelo suporte (via CLI / emergência):**
  ```bash
  php artisan tinker --execute="App\Models\User::where('email', 'usuario@cbngo.org.br')->first()?->tokens()->delete();"
  ```

---

## 4. Perda de dispositivo ou passkey bloqueada

1. A passkey **não substitui a senha**: o usuário ainda pode entrar normalmente usando **e-mail ou CPF + senha**.
2. Após entrar, o usuário pode remover a passkey perdida em **Passkeys** no App (`/passkeys`) ou em **Minhas passkeys** no Filament (`/juban/passkeys` / `/conselho-fiscal/passkeys`).
3. Caso o suporte precise remover passkeys de um usuário específico:
   ```bash
   php artisan tinker --execute="App\Models\User::where('email', 'usuario@cbngo.org.br')->first()?->passkeys()->delete();"
   ```
   *(A exclusão da passkey **não** invalida assinaturas eletrônicas já registradas no histórico da JUBAN/Conselho Fiscal.)*

---

## 5. Diagnóstico rápido de mensagens de erro

| Código HTTP / `code` | Causa provável | Ação recomendada |
| --- | --- | --- |
| `401` (`Unauthenticated`) | Sessão expirada (30 dias padrão) ou revogada em outro dispositivo | O app redireciona automaticamente para `/login`; basta autenticar novamente |
| `403` (`account_inactive`) | Conta marcada como inativa (`is_active = false`) | Verificar status no cadastro de Usuários (`/admin/users`) |
| `403` (`forbidden`) | Papel sem permissão para o módulo/ação | Conferir matriz em `docs/rbac-app.md` e ajustar papel/flags se autorizado |
| `422` (`webauthn_error`) | Passkey cancelada, origem incorreta ou challenge expirado (> 5 min) | Tentar novamente; em produção, conferir `WEBAUTHN_RP_ID` e `WEBAUTHN_ALLOWED_ORIGINS` |
| `429` (`Too Many Requests`) | Rate limit atingido (5 tentativas/min no login por senha) | Aguardar o tempo indicado em `Retry-After` (~1 min) antes de tentar novamente |
