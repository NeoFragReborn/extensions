-- Les annonces publiées se lisent par pages, de la plus récente à la plus ancienne (2026-12-31).

ALTER TABLE `nf_classifieds`
  ADD KEY `idx_parution` (`status`,`created_at`),
  DROP KEY `status`;
