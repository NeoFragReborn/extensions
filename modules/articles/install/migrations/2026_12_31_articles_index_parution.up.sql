-- La liste des billets se lit du plus récent au plus ancien (2026-12-31).

ALTER TABLE `nf_articles`
  ADD KEY `idx_parution` (`published`,`deleted_at`,`date`);
