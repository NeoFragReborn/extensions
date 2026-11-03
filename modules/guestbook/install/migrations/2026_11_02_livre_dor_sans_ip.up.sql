-- Le livre d'or ne garde plus l'adresse IP de ses signataires (audit de sécurité du 2026-11-02) : rien ne s'en servait.
-- Les adresses déjà gardées s'effacent.

UPDATE `nf_guestbook` SET `ip_address` = NULL WHERE `ip_address` IS NOT NULL;
