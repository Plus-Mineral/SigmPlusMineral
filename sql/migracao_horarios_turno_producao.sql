ALTER TABLE `producao_mineracao`
  ADD COLUMN `hora_inicio_turno` time DEFAULT NULL AFTER `horario_amostragem`,
  ADD COLUMN `hora_fim_turno` time DEFAULT NULL AFTER `hora_inicio_turno`;
