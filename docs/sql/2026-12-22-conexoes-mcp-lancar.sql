-- Conexões de IA (MCP): permissão para o assistente registrar lançamentos.
-- Revise antes de rodar. Rode uma única vez no banco de produção, depois de 2026-12-22-conexoes-mcp.sql.
-- Só ACRESCENTA uma coluna; não altera nem apaga dados. As conexões que já existem continuam só consultando.
-- Enquanto a coluna não existir, a opção "Consultar e lançar" fica escondida e nenhum token lança.

ALTER TABLE `mcp_tokens`
  ADD COLUMN `can_write` TINYINT(1) NOT NULL DEFAULT 0 AFTER `token_hint`;

-- Para conferir (todas devem mostrar 0):
-- SELECT `id`, `name`, `can_write` FROM `mcp_tokens`;

-- Para liberar uma conexão que já existe, sem gerar outro token (troque o ID):
-- UPDATE `mcp_tokens` SET `can_write` = 1 WHERE `id` = ID_DA_CONEXAO;

-- Para desfazer (nenhum assistente lança mais; os lançamentos já feitos ficam):
-- ALTER TABLE `mcp_tokens` DROP COLUMN `can_write`;
