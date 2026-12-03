# 10 - Notas de Implementação

## Objetivo

Este documento registra como as regras dos documentos 01 a 09 foram implementadas e as decisões
tomadas onde a documentação não detalhava o comportamento.

---

## Perfis, escopo e permissões

### Escopo de visualização (RN017)

| Perfil | Pedidos e amostras visíveis |
|---|---|
| Vendedor (`representante` no banco) | Somente os pedidos em que é o vendedor responsável |
| Gestor | Os pedidos dos estabelecimentos que gerencia e do seu próprio estabelecimento |
| Administrador | Todos |

O dashboard, as listas, os detalhes, as solicitações de prazo e os contadores do menu respeitam esse escopo.
Clientes e produtos são cadastros compartilhados (sem escopo).

### Permissões (RN022)

- As permissões são fixas e definidas em `config/amostraweb.php` (`permissoes_padrao`). Elas são criadas
  pelas migrations; não há tela para cadastrar permissões.
- Ações por módulo:

| Módulo | Ações |
|---|---|
| Pedidos | visualizar, criar, editar (pedidos não são excluídos - RN023) |
| Amostras | visualizar, criar, editar (inclui aprovar/reprovar o resultado), cancelar, excluir |
| Solicitações de prazo | visualizar, criar, aprovar, excluir (desistir da própria solicitação) |
| Clientes / Produtos | visualizar, criar, editar, excluir, importar |
| Estabelecimentos / Usuários / Permissões e grupos | visualizar, criar, editar, excluir |
| Auditoria | visualizar |

- **Grupos de permissões:** as permissões são liberadas **somente por grupo** (ex.: "Vendedores");
  não existe permissão dada direto ao usuário. O usuário tem a soma das permissões dos seus grupos,
  e os membros são definidos na tela do grupo.
- **Grupos de exemplo:** *Gestores* — pedidos, amostras e solicitações de prazo; clientes e produtos
  só para consulta; sem estabelecimentos e sem a parte de administração (usuários, permissões e logs).
  *Vendedores* — os próprios pedidos e amostras e as solicitações de prazo; clientes e produtos só
  para consulta.
- **Administrador:** tem sempre todas as permissões. As demais telas e o dashboard ficam liberados
  para todos os usuários logados.
- **Aprovação de prazo (RN008):** além da permissão "aprovar", somente o gestor do estabelecimento do
  pedido ou um administrador decide; ninguém decide a própria solicitação.

---

## Pedidos e amostras

- O pedido é cadastrado junto com os produtos; cada produto gera uma amostra com código próprio (fluxo 3-4).
- Códigos de pedido e de amostra são sequenciais de seis dígitos (RN001 / RN002).
- O estabelecimento do pedido é o do vendedor responsável (RN018). Vendedores são sempre o responsável
  pelos próprios pedidos; gestores e administradores escolhem o vendedor e podem trocá-lo (RN004).
- **Status do pedido (decisão):** calculado automaticamente. "Em aberto" enquanto houver amostra em
  análise ou atrasada; "Concluído" quando todas forem aprovadas, reprovadas ou canceladas.
- A amostra não pode trocar de pedido (RN024) e o pedido não pode ficar sem amostras (RN023).

### Ciclo de vida da amostra

```
Em análise ──(prazo vence, automático)──> Atrasada
Em análise / Atrasada ──> Aprovada | Reprovada | Cancelada (com motivo)
Aprovada, Reprovada e Cancelada são finais.
```

- **Atrasada (RN009):** marcada automaticamente pelo sistema, no máximo a cada 10 minutos
  (na primeira requisição de um usuário) e de hora em hora pelo agendador
  (`php artisan amostras:atualizar-atrasadas`). A auditoria registra "Sistema" como responsável.
- **Prazo:** só muda por solicitação aprovada. O novo prazo precisa ser futuro e posterior ao atual.
  Ao aprovar o prazo de uma amostra atrasada, ela volta para "Em análise".
- **Exclusão (RN014):** apenas amostras canceladas, sem deixar o pedido vazio. As solicitações de prazo
  da amostra são excluídas junto e tudo fica registrado na auditoria.

---

## Auditoria e histórico (RN015 / RN016 / RN020)

- Toda criação, alteração (um registro por campo, com valor anterior e novo) e exclusão de pedidos,
  amostras, solicitações, clientes, produtos, estabelecimentos, usuários e grupos é registrada.
- Também são registrados: entrada e saída do sistema, tentativas de acesso negadas, alterações de
  permissões e de membros de grupos, e importações (um registro de resumo por arquivo).
- Senhas: registra-se que foram alteradas, nunca o valor.
- Os registros não podem ser alterados nem excluídos (RNF005).
- Tela de logs: uma linha por ação (os campos salvos juntos aparecem como uma ação só), em frases
  legíveis ("Ana Ribeiro alterou o cliente Vale LTDA"), agrupadas por dia, com cor e ícone por tipo.
  O detalhe mostra o antes e depois de cada campo, quem fez, o registro afetado e de onde foi feito
  (IP e navegador).
- O histórico de uma amostra ou pedido fica no módulo de logs: o botão "Histórico" dessas telas abre
  o log já filtrado (a amostra inclui as solicitações de prazo dela).

---

## Importação do ERP (RN006 / RN025 / RF036 / RF041)

- Formato: CSV exportado do Excel (separador `;` ou `,`, UTF-8 ou Windows-1252).
- As colunas são reconhecidas pelo nome usado nas planilhas do ERP (`Docs/Planilhas`),
  sem diferenciar acentos e maiúsculas. A tela de importação oferece um arquivo-modelo.
- Registros existentes são atualizados pelo código (produto: "Código do produto";
  cliente: "Cód. Empresa"); os demais são criados.
- Campos que o ERP envia como código + descrição são gravados juntos (ex.: "080 - MATERIA PRIMA").
- Clientes: CPF/CNPJ é formatado, o endereço é montado a partir de rua, número, bairro,
  município, UF e CEP, e e-mails inválidos ficam em branco.
- Linhas com problema são ignoradas e listadas no relatório da importação.

---

## Usabilidade e acessibilidade (RNF007 / RNF008)

- Interface em português, com mensagens de validação e páginas de erro (403, 404, 419, 429, 500, 503) traduzidas.
- Todas as combinações de cores de texto têm contraste mínimo de 4,5:1 (WCAG AA).
  Botões e itens em vermelho usam sempre texto branco.
- Navegação completa por teclado (foco visível, link "Pular para o conteúdo", abas com setas),
  leitores de tela (rótulos, títulos em ordem, erros ligados aos campos, mensagens anunciadas)
  e preferência de "reduzir movimento".
- Em telas pequenas, o menu lateral vira uma gaveta; as tabelas se ajustam à largura.
- Login limitado a 5 tentativas por minuto por usuário e IP.
- Ações importantes (aprovar, reprovar, cancelar, inativar, excluir) pedem confirmação numa janela
  do próprio sistema (popup acessível por teclado), não no alerta do navegador.

---

## Identidade visual (RN021)

O sistema usa a identidade do SENAI: azul, vermelho, branco e preto.

| Cor | Valor | Uso |
|---|---|---|
| Azul SENAI | `#004a8d` | títulos, links, painel do login e do perfil |
| Azul escuro | `#002f5c` | faixas e fundos escuros |
| Vermelho SENAI | `#e30613` | botões, item ativo do menu, destaques (texto branco) |
| Vermelho escuro | `#b3050f` | hover dos botões |
| Vermelho para texto | `#c00510` | texto em vermelho sobre fundo claro |
| Branco | `#ffffff` | fundos e texto sobre azul/vermelho |
| Preto | `#000000` | texto principal |

- As cores ficam em `public/css/layout/root.css` (variáveis `--azul-marca*`, `--vermelho-marca*`, `--vermelho-texto*`).
- As cores de situação (verde, vermelho de erro, laranja de alerta) continuam separadas das cores da marca.
- Logotipos em `public/Imagens`: `logo_senai_azul.svg` (fundo claro: topo e páginas de erro) e
  `logo_senai_branco.svg` (fundo azul: login e perfil). Os caminhos ficam em `config/amostraweb.php`
  (`logo_azul` e `logo_branca`); para usar o arquivo oficial do manual de marca, basta trocar os arquivos.

---

## Redefinição de senha ("Esqueci minha senha")

- Na tela de login, "Esqueci minha senha" pede o e-mail da conta e envia um **código de 6 dígitos**.
- O código vale por **15 minutos**, aceita no máximo **5 tentativas erradas** e só pode ser usado uma vez.
  Fica guardado com hash (nunca em texto puro).
- A tela não informa se o e-mail existe (evita descobrir contas). Usuários inativos não recebem código.
- Envio limitado a 3 códigos a cada 10 minutos por e-mail e IP.
- O e-mail do usuário passa a ser único no sistema.
- O envio do código e a troca da senha ficam no log (sem o valor da senha).
- Envio de e-mail: configurado no `.env` (`MAIL_*`). Com `MAIL_MAILER=log`, o e-mail vai para
  `storage/logs/laravel.log` (útil em desenvolvimento).

---

## Dashboard (RF003 / RF004 / RF030 / RF031)

- Números do dia: amostras em análise, com prazo vencido, vencendo nos próximos dias, pedidos em
  aberto e solicitações de prazo (para decidir ou próprias). Cada número abre a lista filtrada.
- Gráfico das amostras enviadas nos últimos 6 meses, separadas pelo resultado; taxa de aprovação
  dos últimos 90 dias; amostras por status; produtos mais enviados.
- Gestores e administradores veem também o desempenho de cada vendedor (amostras e taxa de aprovação).
- Quem tem acesso aos logs vê a atividade recente.
- Tudo respeita o escopo do usuário (RN017). Os gráficos são feitos só com HTML e CSS e têm a
  mesma informação em tabela para leitores de tela.

## Logs: uma ação, várias alterações

- Os registros gravados na mesma operação ficam juntos e aparecem como **uma ação**:
  o pedido e suas amostras ("cadastrou o pedido 000015 com 3 amostras"), o resultado da última
  amostra e a conclusão automática do pedido, a decisão da solicitação e o novo prazo da amostra.
- Usuários que já têm ações no log não podem ser excluídos (só inativados), para o log não perder o autor.

## Dados e modo de demonstração

- `php artisan migrate:fresh --seed` gera seis meses de uso simulado (`HistoricoSeeder`), passando
  pelas regras do sistema.
- `AMOSTRAWEB_DEMO=true` mostra o código de redefinição de senha na tela quando não há servidor de
  e-mail. Desligado por padrão.

## Sandbox (ver o sistema como outro usuário)

- Só administradores. Em Usuários, cada linha tem o botão de sandbox: o sistema passa a ser visto
  com o login, o escopo (RN017) e as permissões daquele usuário, para conferir se estão certos.
- No sandbox é tudo só visualização: qualquer gravação é bloqueada, então nada é criado nem fica
  no log em nome do outro usuário.
- Uma faixa fixa mostra quem está sendo visto e o botão "Sair do sandbox", que volta ao administrador.
- A entrada no sandbox fica no log; sair do sistema dentro do sandbox fica no log como o administrador.
