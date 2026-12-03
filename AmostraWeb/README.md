# AmostraWeb

Sistema para gerenciar o ciclo de vida das amostras enviadas aos clientes:
pedidos, amostras, prazos de avaliação, solicitações de prorrogação, cadastros
(clientes, produtos, estabelecimentos, usuários), permissões e auditoria.

A documentação funcional está na pasta `Docs/` na raiz do repositório.

## Requisitos

- PHP 8.3 ou superior
- Composer
- MySQL 8 (ou SQLite para desenvolvimento)

## Instalação

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configure o banco no `.env` (`DB_CONNECTION`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) e rode:

```bash
php artisan migrate
```

As migrations também criam a lista padrão de permissões (CRUD de cada módulo).

### Dados de exemplo

```bash
php artisan migrate:fresh --seed
```

> **Atenção:** `migrate:fresh` apaga todas as tabelas antes de recriar.

O seed cria os cadastros (3 estabelecimentos, usuários, clientes, produtos e os grupos
"Gestores" e "Vendedores") e depois **simula seis meses de uso do sistema**
(`database/seeders/HistoricoSeeder.php`): os vendedores cadastram pedidos, registram o retorno
dos clientes e pedem prazo, os gestores decidem, o sistema marca as amostras atrasadas. Tudo passa
pelas regras do sistema, então o dashboard, os status e os logs ficam coerentes. As datas
acompanham o dia em que o seed roda.

Usuários de exemplo (senha `senha123`; o administrador `otavio.silva` tem senha própria):

| Login | Perfil | Estabelecimento |
|---|---|---|
| `ana.ribeiro` | Administradora (vê tudo) | Lojas 360 Limeira |
| `carla.mendes` | Gestora | Lojas 360 Limeira |
| `rafael.souza` | Gestor | Campinas e Piracicaba |
| `bruno.lima`, `juliana.costa` | Vendedores | Lojas 360 Limeira |
| `marcos.oliveira`, `fernanda.alves` | Vendedores | Lojas 360 Campinas |
| `lucas.pereira`, `gabriel.santos` | Vendedores | Lojas 360 Piracicaba |
| `patricia.rocha` | Vendedora inativa (não consegue entrar) | Lojas 360 Piracicaba |

### Modo demonstração

Para apresentar o sistema, ligue no `.env`:

```env
AMOSTRAWEB_DEMO=true
```

Sem servidor de e-mail (`MAIL_MAILER=log`), o código do "Esqueci minha senha" aparece na tela.

> Nunca ligue o modo demonstração em produção.

### Sandbox (ver o sistema como outro usuário)

Em **Usuários**, o administrador tem o botão <i>sandbox</i> (ícone de agente secreto) em cada linha:
o sistema passa a aparecer exatamente como para aquele usuário (menu, telas, dados e permissões).
Serve para conferir se as permissões estão certas. No sandbox **nada é salvo** (salvar, aprovar,
excluir... é bloqueado) e uma faixa no rodapé mostra quem está sendo visto, com o botão
**Sair do sandbox**. A entrada no sandbox fica registrada nos logs.

### Roteiro sugerido para a apresentação

1. **Login como Administradora** → Dashboard: números do dia, gráfico dos últimos 6 meses,
   taxa de aprovação, prazos vencendo, desempenho dos vendedores e atividade recente.
2. **Pedidos → Novo pedido**: escolha cliente, vendedor e produtos. Cada produto vira uma amostra
   com código automático e prazo de avaliação.
3. **Amostra**: registre "Aprovada pelo cliente" (confirmação em janela própria). Se era a última
   amostra em aberto, o pedido é concluído sozinho.
4. **Solicitações de prazo**: aprove uma solicitação; o prazo da amostra muda na hora.
5. **Usuários → sandbox da Carla** (gestora): o menu mostra só a operação e os cadastros para
   consulta (sem estabelecimentos e administração), e o dashboard só o estabelecimento dela. Saia do sandbox e entre no do **Bruno** (vendedor): só os próprios pedidos, sem acesso a
   usuários e logs. Tente salvar algo: o sandbox bloqueia.
6. **Logs** (como Administradora): tudo o que aconteceu, em frases; abra uma ação para ver o
   antes e depois, quem fez, IP e navegador. Na amostra, o botão **Histórico** filtra só ela.
7. **Permissões**: grupos com as permissões de cada módulo; os membros recebem as permissões.
8. **Esqueci minha senha**: com o modo demonstração, o código aparece na tela.

## E-mail (redefinição de senha)

O "Esqueci minha senha" envia um código por e-mail. Em desenvolvimento, com `MAIL_MAILER=log`,
o e-mail é gravado em `storage/logs/laravel.log`. Para enviar de verdade, configure o SMTP no `.env`:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.suaempresa.com.br
MAIL_PORT=587
MAIL_USERNAME=usuario
MAIL_PASSWORD=senha
MAIL_FROM_ADDRESS="nao-responda@suaempresa.com.br"
```

## Rodando

```bash
php artisan serve
```

### Rotina automática (status "Atrasada")

Amostras em análise com o prazo vencido passam para **Atrasada** automaticamente (RN009).
Isso acontece de duas formas:

1. A cada 10 minutos, na primeira requisição de um usuário logado (funciona sem configuração).
2. Pelo agendador do Laravel, de hora em hora. Em produção, configure o cron do servidor:

```bash
* * * * * cd /caminho/do/projeto && php artisan schedule:run >> /dev/null 2>&1
```

Para rodar manualmente: `php artisan amostras:atualizar-atrasadas`.

## Testes

```bash
php artisan test
```

Os testes usam SQLite em memória e cobrem login, permissões, escopo por perfil,
pedidos, ciclo de vida da amostra, solicitações de prazo, importação do ERP,
redefinição de senha, logs, dados de demonstração e a abertura de todas as telas.

## Onde fica cada coisa

| O quê | Onde |
|---|---|
| Nome, logos (SENAI), módulos e permissões padrão | `config/amostraweb.php` |
| Regras de cada entidade | `app/Models` (ex.: `Amostra::alterarStatus`, `Pedido::visivelPara`) |
| Logs automáticos (com IP) | `app/Models/Concerns/Auditavel.php` e `app/Models/Log.php` |
| Código sequencial (000001…) | `app/Models/Concerns/GeraCodigoSequencial.php` |
| Bloqueio por permissão | `app/Http/Middleware/VerificarPermissao.php` + `routes/web.php` |
| Importação CSV do ERP | `app/Services/Importacao` |
| Menu lateral | `app/View/Composers/MenuComposer.php` |
| Traduções (pt-BR) | `lang/pt_BR` |
| Estilos e cores (identidade SENAI) | `public/css/layout` (cores em `root.css`; ver Docs/10) |
| Comportamentos comuns (abas, máscaras, menu) | `public/js/app.js` |
