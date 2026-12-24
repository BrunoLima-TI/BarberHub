# Barbearia Hub

SaaS multiempresa para gestão de barbearias, construído com **Laravel 13**, **PHP 8.5**, **PostgreSQL 18**, **Blade**, **Tailwind CSS** e **Vite**.

O sistema permite que cada empresa gerencie sua equipe, clientes, serviços, agenda, atendimentos, pagamentos, comissões e relatórios com isolamento rigoroso por `company_id`.

---

## Funcionalidades

### Autenticação e multiempresa
- Login, registro e logout com sessão regenerada e rate limit no login.
- Um usuário pode pertencer a várias empresas por meio de memberships (`owner`, `admin`, `barber`).
- Empresa ativa resolvida no backend por sessão + memberships, com troca de empresa autorizada.
- Isolamento por tenant via `TenantContext`, trait `BelongsToCompany` (escopo global fail-closed) e `company_id` nunca aceito do request como autorização.

### Dashboard
- Visão geral com próximos agendamentos, equipe e indicadores financeiros do dia.
- Para owner/admin: faturamento, recebimentos e quebra por forma de pagamento.
- Para barbeiro: somente seus próprios atendimentos, recebimentos e próximos clientes.

### Clientes
- CRUD de clientes com busca por nome/telefone/e-mail, filtro por status, paginação e ativação/desativação.

### Barbeiros e convites
- CRUD de barbeiros com busca, filtro, paginação e status ativo/inativo.
- Convites por link com token hash SHA-256, uso único, expiração de 7 dias, revogação e reenvio.
- Aceite de convite para usuário novo ou existente, criando vínculo entre `Barbers` e `Users`.
- Barbeiro inativo ou sem vínculo ativo não acessa Agenda, Caixa, Comissões ou Relatórios.

### Serviços
- CRUD de serviços com nome, descrição, duração, preço base e status.
- Preço mínimo de R$ 0,01 no cadastro/edição.

### Agenda
- Agendamentos com barbeiro, cliente, serviço, duração, início/fim, status, origem e notas.
- Validação de conflitos de horário no servidor com transações e locks.
- Reagendamento, cancelamento idempotente e snapshots de preço/duração.
- Timezone da empresa respeitado na validação e exibição.

### Caixa / PDV / Registrar Ganho
- Atendimento avulso ou conclusão de agendamento.
- Múltiplos serviços por atendimento com snapshots de nome, preço e duração.
- Pagamentos em Pix, dinheiro, crédito e débito, incluindo pagamento dividido.
- Idempotência no registro avulso e na conclusão de agendamento.
- Estorno com motivo e histórico preservado.
- Seleção de barbeiros ativos da empresa atual; barbeiro vinculado registra apenas para si.

### Comissões
- Regra percentual padrão da empresa e regra específica por barbeiro (0–100%, até 2 casas decimais).
- Cálculo por item de atendimento, com arredondamento meio-para-cima em centavos.
- Snapshot de serviço, base, percentual, valor, origem e regra.
- Comissões `pending` e `cancelled`; estorno cancela pendências sem apagar histórico.
- Owner/admin gerenciam regras e veem todas as comissões; barbeiro vê apenas as próprias.

### Relatórios
- Visão geral: faturamento, atendimentos concluídos, ticket médio, comissões pendentes e recebimentos.
- Faturamento por dia, semana ou mês, com comparação ao período anterior e gráfico em barras.
- Ranking de serviços por snapshot histórico (`service_order_items`).
- Recebimentos por método (Pix, dinheiro, crédito, débito), com split sem duplicar o total.
- Desempenho dos barbeiros com faturamento, ticket médio, comissões pendentes e participação.
- Filtros: hoje, últimos 7 dias, últimos 30 dias, este mês, mês anterior e período personalizado; agrupamento e filtro por barbeiro para owner/admin.
- Visão restrita do barbeiro vinculado ativo, sempre forçada para o próprio `barber_id`.
- Exportação CSV (`overview`, `revenue`, `services`, `payments`, `barbers`) com os mesmos filtros, permissões e dados do servidor.

---

## Perfis e permissões

| Perfil | Acesso |
|---|---|
| **Owner** | Administra empresa, equipe, convites, catálogo, agenda, caixa, comissões e relatórios da empresa ativa. |
| **Admin** | Opera agenda, clientes, barbeiros, serviços, caixa, comissões e relatórios da empresa ativa. |
| **Barber** | Acessa apenas seus próprios agendamentos, atendimentos/recebimentos, comissões e relatórios restritos; não gerencia equipe, regras, estornos nem visão financeira geral. |

Toda autorização é aplicada no backend por Policies/Gates e escopo de tenant; esconder links na interface é apenas complementar.

---

## Arquitetura financeira

- Valores monetários usam `numeric/decimal` e cálculos em centavos inteiros.
- **Faturamento:** soma de `service_orders.price` de atendimentos `paid` no período.
- **Valores recebidos:** soma de `payments.amount` vinculada a esses atendimentos pagos; pagamentos divididos são contabilizados por método sem duplicar o total.
- **Comissões:** soma de comissões `pending` de atendimentos pagos; comissões `cancelled` e atendimentos estornados são excluídos.
- Snapshots preservam histórico de preços, durações, nomes de serviços e regras de comissão.
- Agendamento, atendimento, itens, pagamentos e comissões são persistidos em transações.
- Relatórios são somente leitura e calculados por agregações SQL no PostgreSQL, sem tabelas duplicadas de dados financeiros.

---

## Requisitos

- PHP 8.5+ (desenvolvido/testado com PHP 8.5.12) com extensões `pdo_pgsql`, `mbstring`, `openssl`, `curl`, `zip`, `fileinfo`, `intl`, `bcmath`.
- Composer 2.
- Node.js 20+ e npm.
- PostgreSQL 18.

---

## Instalação local

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configure o PostgreSQL no `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=barberhub
DB_USERNAME=barberhub
DB_PASSWORD=sua_senha
```

Crie usuário e bancos (exemplo):

```sql
CREATE ROLE barberhub WITH LOGIN PASSWORD 'sua_senha';
CREATE DATABASE barberhub OWNER barberhub;
CREATE DATABASE barberhub_test OWNER barberhub;
```

Execute migrations e seed opcional:

```bash
php artisan migrate
php artisan db:seed
```

Compile os assets e suba a aplicação:

```bash
npm install
npm run build
php artisan serve
```

Acesse `http://localhost:8000`.

### Contas de demonstração

Criadas apenas em ambiente `local`/`testing` pelo seeder:

- **Owner:** `demo@barberhub.test` / `Demo@Barbearia#2026` — Barbearia Demo.
- **Barbeiro:** `barbeiro@barberhub.test` / `Barbeiro@123456` — vinculado ao barbeiro Rafael Almeida.
- **Owner padrão do `DatabaseSeeder`:** `owner@barberhub.test` / `password` — Barbearia Central.

> Para o PDV listar barbeiros, é necessário que exista pelo menos um barbeiro **ativo** na empresa ativa.

---

## Testes e qualidade

Os testes usam PostgreSQL real no banco `barberhub_test` (configurado em `phpunit.xml`).

```bash
php artisan test --compact
vendor/bin/pint --format agent
npm run build
```

Suíte atual: **242 testes / 2318 assertions**, cobrindo autenticação, isolamento multiempresa, Agenda, Caixa/PDV, Convites, Comissões, Relatórios, permissões, snapshots, estornos, idempotência, filtros inválidos, timezone e exportações CSV.

---

## Estrutura principal

```text
app/
  Actions/            Ações de domínio (registro, criação de empresa)
  Enums/              Papéis, status e métodos de pagamento
  Http/Controllers/   Controllers HTTP
  Http/Requests/      Validação e autorização de entrada
  Models/             Models Eloquent e trait BelongsToCompany
  Policies/           Autorização por perfil e tenant
  Services/           Regras de Agenda, Caixa, Comissões e Relatórios
  Support/            TenantContext, SearchPattern e utilitários
database/
  migrations/         Estrutura PostgreSQL, constraints e índices
  seeders/            DatabaseSeeder e DemoSeeder
resources/views/      Interface Blade + Tailwind (tema escuro/dourado)
routes/web.php        Rotas web autenticadas e públicas
tests/Feature/        Testes de integração por módulo
```

---

## Segurança e multi-tenancy

- Todas as entidades de negócio são isoladas por `company_id` via `TenantContext` + `BelongsToCompany`.
- Consultas, relatórios, exports, jobs e operações por ID validam o tenant ativo.
- `company_id`, `barber_id` e outros identificadores enviados pelo frontend nunca são aceitos como prova de autorização.
- Form Requests, Policies/Gates, allowlists, CSRF, rate limits e validações server-side são aplicados nas rotas privadas.
- Exportações CSV neutralizam fórmulas em nomes de serviços/barbeiros e usam os mesmos filtros e permissões da tela.
- `.env`, credenciais, logs, dependências e artefatos locais não são versionados.
- Ferramentas de IA, prompts/agentes e documentação interna de desenvolvimento estão no `.gitignore` e não são rastreados pelo repositório.

---

## Limitações conhecidas

- Convites exibem o link uma única vez para envio manual; não há envio de e-mail configurado.
- Não há gateway de pagamento, planos/assinaturas, Google Calendar, chatbot ou integrações externas nesta etapa.
- Relatórios não incluem agendamentos/ocupação/faltas nem filtros por serviço/cliente nesta versão.
- Exportações CSV são síncronas.
- Testes de concorrência real multi-processo e E2E de navegador não fazem parte da suíte atual.

---

## Licença

MIT — consulte `LICENSE`.
