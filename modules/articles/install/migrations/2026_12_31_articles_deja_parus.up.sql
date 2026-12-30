-- Écrit dans une autre langue que celle de la tâche planifiée, un billet programmé n'était jamais annoncé (2026-12-31). La
-- correction les annoncerait tous d'un coup, des mois après, par notifications et sur Discord : ceux parus depuis plus d'un
-- jour sont tenus pour annoncés. Ceux de la corbeille aussi : restaurés, ils ne doivent pas l'être non plus.

UPDATE `nf_articles` SET `announced_at` = NOW()
WHERE `published` = '1' AND `announced_at` IS NULL AND `date` < NOW() - INTERVAL 1 DAY;
