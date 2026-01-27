# Migração: Suporte a Subespaços

## Descrição
Esta migração adiciona suporte para identificar e exibir subespaços (espaços filhos de outros espaços) no sistema.

## Alterações no Banco de Dados

### Novos Campos na Tabela `espacos`
- `parent_id`: ID interno do espaço pai (FK para espacos.id)
- `parent_external_id`: ID externo do espaço pai da API do Mapa Cultural

## Como Aplicar a Migração

### Via Docker
```bash
# Entre no container do MySQL
docker compose exec mysql bash

# Execute a migração
mysql -u root -prootpassword mapacultural < /docker-entrypoint-initdb.d/migrations/001_add_parent_id.sql
```

### Via MAMP (MySQL local)
```bash
# Navegue até o diretório do projeto
cd /Applications/MAMP/htdocs/mapas_espacos

# Execute a migração
/Applications/MAMP/Library/bin/mysql -u root -p mapacultural < database/migrations/001_add_parent_id.sql
```

### Via PHPMyAdmin
1. Acesse PHPMyAdmin
2. Selecione o banco de dados `mapacultural`
3. Vá em "SQL"
4. Copie e cole o conteúdo do arquivo `database/migrations/001_add_parent_id.sql`
5. Execute

## Após Aplicar a Migração

Execute uma nova sincronização para que os dados de subespaços sejam capturados:

```bash
# Via terminal
docker compose exec php php /var/www/html/cron/sync_espacos.php

# Ou use o botão "Sincronizar" no dashboard
```

## Alterações Funcionais

1. **Nova coluna na tabela**: "Espaço Pai" - exibe o nome do espaço pai se o registro for um subespaço
2. **ID exibido**: Agora mostra apenas o ID do Mapa Cultural (external_id) ao invés do ID interno
3. **Novo filtro**: Filtro por "Data de Criação" para listar espaços criados a partir de uma data específica
4. **Exportação CSV**: Inclui coluna "Espaço Pai" e usa ID do Mapa Cultural

## Verificação

Após aplicar a migração, verifique se os campos foram criados:

```sql
DESCRIBE espacos;
```

Você deve ver as novas colunas:
- `parent_id`
- `parent_external_id`
