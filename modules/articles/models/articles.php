<?php
declare(strict_types=1);
/**
 * https://neofr.ag
 */

namespace NF\Modules\Articles\Models;

use NF\NeoFrag\Erreur_SQL;
use NF\NeoFrag\Loadables\Model;

class Articles extends Model
{
	// Back-end de parution programmée partagé avec le module news (announce / publish_scheduled /
	// increment_views). La présentation reste propre à articles (blog long : sommaire, temps de lecture).
	use \NF\NeoFrag\Traits\Publishable_Content;

	protected function publishable_config(): array
	{
		return [
			'table'         => 'nf_articles',
			'id'            => 'article_id',
			'lang_table'    => 'nf_articles_lang',
			'type'          => 'article',
			'url_prefix'    => 'articles',
			'notif_message' => 'Nouvel article : %s',
		];
	}

	/** Les billets, du plus récent au plus ancien. Sans `$contenu`, leur texte entier n'est pas lu. */
	public function get_articles($filter = '', $filter_data = '', bool $contenu = TRUE)
	{
		$this->_visibles($filter, $filter_data);

		return $this->db	->select('a.*', 'al.title', 'al.excerpt', $contenu ? 'al.content' : '"" as content', 'al.tags',
									'IFNULL(a.image_id, c.image_id) as image',
									'c.icon_id as category_icon', 'c.name as category_name', 'cl.title as category_title',
									'u.id as user_id', 'u.username', 'up.avatar', 'up.sex')
							->get();
	}

	/** @var array<string, list<array<string, mixed>>> Les sommaires déjà lus pendant cette requête. */
	static private array $_sommaires = [];

	/**
	 * Ce qu'il faut savoir de TOUS les billets visibles pour compter, classer et relier — catégories, tags, archives, les plus
	 * lus, le précédent et le suivant —, sans leur texte, une fois par page : chaque lecture d'un billet, et chaque widget du
	 * Blog, relisait tous les billets avec leur contenu (audit du 2026-12-29). Le contenu se lit ensuite, pour ceux que la page
	 * montre (get_billets()).
	 *
	 * @return list<array<string, mixed>>
	 */
	public function get_sommaire($filter = '', $filter_data = ''): array
	{
		$cle = implode('|', [$this->config->lang->info()->name, (int) $this->url->admin, $filter, $filter_data]);

		if (!isset(self::$_sommaires[$cle]))
		{
			$this->_visibles($filter, $filter_data);

			self::$_sommaires[$cle] = array_values((array) $this->db	->select('a.article_id', 'a.category_id', 'a.user_id', 'a.date', 'a.views', 'a.featured', 'a.series_order', 'al.title', 'al.tags',
																				'IFNULL(a.image_id, c.image_id) as image', 'c.name as category_name', 'cl.title as category_title')
																		->get());
		}

		return self::$_sommaires[$cle];
	}

	/**
	 * Ces billets du sommaire, au complet, dans le même ordre.
	 *
	 * @param array<array<string, mixed>> $lignes des lignes de get_sommaire()
	 * @return list<array<string, mixed>>
	 */
	public function get_billets(array $lignes, $filter = '', $filter_data = ''): array
	{
		$ids = array_map(static fn (array $b): int => (int) $b['article_id'], array_values($lignes));

		if (!$ids)
		{
			return [];
		}

		$this->_visibles($filter, $filter_data);
		$this->db->where('a.article_id', $ids);

		$billets = array_column((array) $this->db	->select('a.*', 'al.title', 'al.excerpt', 'al.content', 'al.tags',
															'IFNULL(a.image_id, c.image_id) as image',
															'c.icon_id as category_icon', 'c.name as category_name', 'cl.title as category_title',
															'u.id as user_id', 'u.username', 'up.avatar', 'up.sex')
													->get(), NULL, 'article_id');

		return array_values(array_filter(array_map(static fn (int $id) => $billets[$id] ?? NULL, $ids)));
	}

	/** Commence la requête : les billets que celui qui regarde peut voir, dans la langue affichée. */
	private function _visibles($filter, $filter_data): void
	{
		/*
		 * La langue d'une LISTE est celle qu'on demande — sauf pour la page d'une catégorie, qui
		 * est une page de contenu comme une autre. Si la catégorie n'existe que dans une langue,
		 * la lister dans une autre rendait une liste vide, donc un 404 pour le visiteur. On sert
		 * alors la langue de la catégorie, et la page le dit.
		 */
		$lang = $filter == 'category' && !empty($filter_data)
			? $this->langue_du_contenu('nf_articles_categories_lang', 'category_id', $filter_data)
			: $this->config->lang->info()->name;

		$this->db	->from('nf_articles a')
					->join('nf_articles_categories c',       'a.category_id = c.category_id')
					->join_lang('nf_articles_categories_lang cl', 'category_id', 'c.category_id', $lang)
					->join('nf_user u',                      'a.user_id     = u.id AND u.deleted = "0"')
					->join('nf_user_profile up',             'up.id         = u.id')
					->where('a.deleted_at', NULL)
					->order_by('a.date DESC', 'a.article_id DESC');

		/*
		 * Côté public, la liste est dans la langue DEMANDÉE : une billet écrit en allemand n'a rien à faire
		 * dans la liste française. Dans l'administration, c'est l'inverse : la liste doit tout montrer, sinon un
		 * contenu pas encore traduit dans la langue où l'on travaille est INVISIBLE, et on ne peut pas l'ouvrir
		 * pour le traduire — c'est ce qui arrivait (2026-10-14). On y sert la meilleure traduction du titre.
		 */
		if ($this->url->admin)
		{
			$this->db->join_lang('nf_articles_lang al', 'article_id', 'a.article_id', $lang);
		}
		else
		{
			$this->db->join('nf_articles_lang al', 'a.article_id = al.article_id')->where('al.lang', $lang);
		}

		if (!empty($filter) && !empty($filter_data))
		{
			if ($filter == 'tag')
			{
				$this->db->where('al.tags FIND_IN_SET', $filter_data);
			}
			else if ($filter == 'category')
			{
				$this->db->where('a.category_id', $filter_data);
			}
			else if ($filter == 'user')
			{
				$this->db->where('a.user_id', (int) $filter_data);
			}
			else if ($filter == 'month' && preg_match('/^\d{4}-\d{2}$/', (string) $filter_data))
			{
				// Un mois d'archives : du premier jour inclus au premier du mois suivant exclu.
				$debut = $filter_data.'-01 00:00:00';
				$this->db->where('a.date >=', $debut)->where('a.date <', date('Y-m-d H:i:s', (int) strtotime($debut.' +1 month')));
			}
			else if ($filter == 'series')
			{
				$this->db->where('a.series_id', (int) $filter_data);
			}
		}

		if (!$this->url->admin)
		{
			// Publication programmée : une date future masque l'article jusqu'à son heure.
			$this->db->where('a.published', TRUE)->where('a.date <=', date('Y-m-d H:i:s'));
		}
	}

	public function get_article($article_id)
	{
		// Résolu AVANT la requête : `$this->db` est un constructeur partagé, et l'interroger au
		// milieu d'une chaîne écrase celle qu'on est en train de bâtir.
		// La catégorie suit la langue de l'article : elles sont saisies ensemble, et un article
		// servi en repli doit porter le libellé de catégorie de SA version.
		/*
		 * Côté public, un billet monolingue est servi dans SA langue, avec son bandeau. Dans l'administration, au
		 * contraire, on ouvre la langue demandée EXACTEMENT, jointe à gauche : un billet pas encore traduit s'ouvre
		 * avec ses champs vides, prêts à l'écrire. Avec le repli, l'écran allemand montrait le texte français — et
		 * l'enregistrait en allemand au premier clic (2026-10-14).
		 */
		$lang = $this->url->admin
			? (string) $this->config->lang->info()->name
			: $this->langue_du_contenu('nf_articles_lang', 'article_id', $article_id);

		$exacte = preg_match('/^[a-z]{2}$/', (string) $lang) ? (string) $lang : 'fr';

		$article = $this->db	->select('a.*', 'al.title', 'al.excerpt', 'al.content', 'al.tags',
										'IFNULL(a.image_id, c.image_id) as image',
										'c.icon_id as category_icon', 'c.name as category_name', 'cl.title as category_title',
										'u.id as user_id', 'u.username', 'up.avatar', 'up.sex')
								->from('nf_articles a')
								->join('nf_articles_lang al',            'a.article_id  = al.article_id AND al.lang = "'.$exacte.'"', $this->url->admin ? 'LEFT' : '')
								->join('nf_articles_categories c',       'a.category_id = c.category_id')
								->join_lang('nf_articles_categories_lang cl', 'category_id', 'c.category_id', $lang)
								->join('nf_user u',                      'a.user_id     = u.id AND u.deleted = "0"')
								->join('nf_user_profile up',             'up.id         = u.id')
								->where('a.article_id', $article_id)
								->where('a.deleted_at', NULL)
								->row();

		// Hors admin : masque un article non publié OU programmé (date de publication future).
		if ($article && !$this->url->admin && (!$article['published'] || strtotime($article['date']) > time()))
		{
			return [];
		}

		return $article;
	}

	/** FALSE quand la base refuse : la corbeille le dit, au lieu de compter l'élément comme restauré. */
	public function restore_article($article_id): bool
	{
		return $this->db->where('article_id', (int)$article_id)
						->update('nf_articles', 'deleted_at = NULL, deleted_by = NULL') !== NULL;
	}

	// Purge : suppression définitive (image + lignes + lang + commentaires associés).
	public function purge_article($article_id): bool
	{
		$article_id = (int)$article_id;

		$this->db->transaction();

		try
		{
			if ($comments = $this->module('comments'))
			{
				$comments->delete('articles', $article_id);
			}

			if ($image_id = (int) $this->db->select('image_id')->from('nf_articles')->where('article_id', $article_id)->row())
			{
				NeoFrag()->model2('file', $image_id)->delete();
			}

			$this->db->where('article_id', $article_id)->delete('nf_articles');
			$this->db->where('article_id', $article_id)->delete('nf_articles_lang');

			$this->db->commit();

			return TRUE;
		}
		catch (Erreur_SQL)
		{
			$this->db->rollback();

			return FALSE;
		}
		catch (\Throwable $e)
		{
			$this->db->rollback();
			throw $e;
		}
	}

	/**
	 * Une série du Blog, son titre et sa présentation dans la langue affichée — ou, à
	 * défaut, dans celle où elle a été écrite.
	 *
	 * @return array{series_id: int, title: string, description: string}|null
	 */
	public function get_series(int $series_id): ?array
	{
		$serie = $this->db	->select('s.series_id', 'sl.title', 'sl.description')
							->from('nf_articles_series s')
							->join_lang('nf_articles_series_lang sl', 'series_id', 's.series_id')
							->where('s.series_id', $series_id)
							->row();

		return is_array($serie) && $serie ? ['series_id' => (int) $serie['series_id'], 'title' => (string) $serie['title'], 'description' => (string) $serie['description']] : NULL;
	}

	/**
	 * Toutes les séries, avec leur nombre de parties (brouillons compris : c'est la liste de
	 * l'administration).
	 *
	 * @return array<int, array{series_id: int, title: string, description: string, parts: int}>
	 */
	public function get_series_list(): array
	{
		$series = [];

		foreach ($this->db	->select('s.series_id', 'sl.title', 'sl.description', 'COUNT(a.article_id) AS parts')
							->from('nf_articles_series s')
							->join_lang('nf_articles_series_lang sl', 'series_id', 's.series_id')
							->join('nf_articles a', 'a.series_id = s.series_id AND a.deleted_at IS NULL', 'LEFT')
							->group_by('s.series_id')
							->order_by('sl.title')
							->get() as $s)
		{
			$series[(int) $s['series_id']] = ['series_id' => (int) $s['series_id'], 'title' => (string) $s['title'], 'description' => (string) $s['description'], 'parts' => (int) $s['parts']];
		}

		return $series;
	}

	/**
	 * Enregistre une série (création si $series_id est NULL) : son titre et sa présentation dans $lang. Rend son numéro, ou
	 * NULL si la base refuse : le texte se remplaçait en deux temps, et un refus au second l'effaçait.
	 */
	public function save_series(?int $series_id, string $lang, string $title, string $description): ?int
	{
		$this->db->transaction();

		try
		{
			if ($series_id === NULL)
			{
				$series_id = (int) $this->db->insert('nf_articles_series', ['series_id' => NULL]);
			}

			$this->db->where('series_id', $series_id)->where('lang', $lang)->delete('nf_articles_series_lang');
			$this->db->insert('nf_articles_series_lang', ['series_id' => $series_id, 'lang' => $lang, 'title' => $title, 'description' => $description]);

			$this->db->commit();

			return $series_id;
		}
		catch (Erreur_SQL)
		{
			$this->db->rollback();

			return NULL;
		}
		catch (\Throwable $e)
		{
			$this->db->rollback();
			throw $e;
		}
	}

	/** Supprime une série : ses billets restent, ils n'en font simplement plus partie. */
	public function delete_series(int $series_id): bool
	{
		$this->db->transaction();

		try
		{
			$this->db->where('series_id', $series_id)->update('nf_articles', ['series_id' => NULL, 'series_order' => 0]);
			$this->db->where('series_id', $series_id)->delete('nf_articles_series');

			$this->db->commit();

			return TRUE;
		}
		catch (Erreur_SQL)
		{
			$this->db->rollback();

			return FALSE;
		}
		catch (\Throwable $e)
		{
			$this->db->rollback();
			throw $e;
		}
	}

	public function get_categories()
	{
		return $this->db	->select('c.category_id', 'c.name', 'cl.title', 'COUNT(a.article_id) AS articles_count')
							->from('nf_articles_categories c')
							->join_lang('nf_articles_categories_lang cl', 'category_id', 'c.category_id')
							->join('nf_articles a',                  'c.category_id = a.category_id AND a.deleted_at IS NULL', 'LEFT')
							->group_by('c.category_id')
							->order_by('cl.title')
							->get();
	}
}
