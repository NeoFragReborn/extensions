-- Les votes se comptent par réponse, et ceux d'un membre se cherchent à chaque affichage d'un sondage : les deux relisaient tous
-- les votes du site (2026-12-31).

ALTER TABLE `nf_surveys_votes`
  ADD KEY `idx_option` (`option_id`),
  ADD KEY `idx_user` (`user_id`,`survey_id`);
