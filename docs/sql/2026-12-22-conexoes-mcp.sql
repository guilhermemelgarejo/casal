-- Conexões de IA (MCP): tokens que o casal gera na tela para um assistente consultar os dados.
-- Revise antes de rodar. Rode uma única vez no banco de produção (por exemplo, pelo phpMyAdmin).
-- Só CRIA uma tabela nova; não altera nem apaga dados existentes.
-- Enquanto a tabela não existir, a tela fica escondida e o endereço /mcp recusa todas as conexões.
-- O token não é guardado: só o hash SHA-256 e os 4 últimos caracteres, para reconhecê-lo na lista.

CREATE TABLE `mcp_tokens` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `couple_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_hint` CHAR(4) NOT NULL,
  `last_used_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mcp_tokens_token_hash_unique` (`token_hash`),
  KEY `mcp_tokens_couple_id_index` (`couple_id`),
  KEY `mcp_tokens_user_id_index` (`user_id`),
  CONSTRAINT `mcp_tokens_couple_id_foreign` FOREIGN KEY (`couple_id`) REFERENCES `couples` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mcp_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Para conferir:
-- SHOW CREATE TABLE `mcp_tokens`;

-- Para desfazer (desconecta todos os assistentes; não afeta os dados financeiros):
-- DROP TABLE `mcp_tokens`;
