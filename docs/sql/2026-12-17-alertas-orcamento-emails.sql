-- Alertas de orçamento: lista de e-mails que recebem os avisos, por casal.
-- Revise antes de rodar. Rode uma única vez no banco de produção (por exemplo, pelo phpMyAdmin).
-- Só ADICIONA uma coluna opcional; não altera nem apaga dados existentes.
-- Enquanto a coluna não existir, o sistema esconde o campo e envia os avisos
-- para os membros do casal com e-mail confirmado.

ALTER TABLE `couples`
  ADD COLUMN `budget_alert_emails` TEXT NULL DEFAULT NULL AFTER `spending_alert_threshold`;

-- Para conferir:
-- SHOW COLUMNS FROM `couples` LIKE 'budget_alert_emails';

-- Para desfazer (apaga apenas a lista de e-mails dos avisos):
-- ALTER TABLE `couples` DROP COLUMN `budget_alert_emails`;
