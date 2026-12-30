ALTER TABLE `nf_classifieds`
  ADD KEY `status` (`status`),
  DROP KEY `idx_parution`;
