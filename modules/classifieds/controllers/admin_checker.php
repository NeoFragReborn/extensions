<?php
declare(strict_types=1);
namespace NF\Modules\Classifieds\Controllers;
use NF\NeoFrag\Loadables\Controllers\Module_Checker;

class Admin_Checker extends Module_Checker
{
	public function index($page = '')
	{
		// La LISTE montre la meilleure traduction ; l'écran d'ÉDITION ouvre la langue où l'on travaille.
		$cats = NeoFrag()->db	->select('c.id', 'cl.title', 'c.sort_order', 'COUNT(a.id) AS nb')
								->from('nf_classifieds_categories c')
								->join_lang('nf_classifieds_categories_lang cl', 'category_id', 'c.id', NULL, 'LEFT')
								->join('nf_classifieds a', 'c.id = a.category_id', 'LEFT')
								->group_by('c.id')
								->order_by('c.sort_order ASC')
								->get();

		$cat_ids = [];
		foreach ($cats as $c) { $cat_ids[(int)$c['id']] = TRUE; }

		$filters = [
			'q'        => isset($_GET['q']) ? trim((string)$_GET['q']) : '',
			'category' => isset($_GET['category']) && isset($cat_ids[(int)$_GET['category']]) ? (int)$_GET['category'] : 0,
			'status'   => isset($_GET['status']) && in_array($_GET['status'], ['pending', 'published', 'closed', 'rejected'], TRUE) ? $_GET['status'] : ''
		];

		$db = NeoFrag()->db	->select('a.id', 'a.title', 'a.ad_type', 'a.price', 'a.status', 'a.views', 'cl.title AS cat_title', 'u.username AS author', 'u.id AS author_id', 'UNIX_TIMESTAMP(a.created_at) AS created_ts')
							->from('nf_classifieds a')
							->join('nf_classifieds_categories c', 'a.category_id = c.id', 'LEFT')
							->join_lang('nf_classifieds_categories_lang cl', 'category_id', 'c.id', NULL, 'LEFT')
							->join('nf_user u', 'a.user_id = u.id', 'LEFT');

		if ($filters['q'] !== '')
		{
			$db->where(...nf_recherche($filters['q'], ['a.title']));
		}
		if ($filters['category'])
		{
			$db->where('a.category_id', $filters['category']);
		}
		if ($filters['status'] !== '')
		{
			$db->where('a.status', $filters['status']);
		}

		$ads = $db->order_by("FIELD(a.status, 'pending','published','closed','rejected') ASC, a.created_at DESC")->get();

		$pending = (int)NeoFrag()->db->select('COUNT(*)')->from('nf_classifieds')->where('status', 'pending')->row();

		$filters['matched'] = count($ads);
		$filters['pending'] = $pending;
		$filters['active']  = $filters['q'] !== '' || $filters['category'] || $filters['status'] !== '';

		$filters['sort_cols'] = ['date' => $this->lang('Date'), 'title' => $this->lang('Titre'), 'views' => $this->lang('Vues'), 'price' => $this->lang('Prix')];
		list($ads, $filters['sort']) = $this->sort_items($ads, ['date' => 'created_ts', 'title' => 'title', 'views' => 'views', 'price' => 'price'], 'date', 'desc');

		return [$cats, $this->module->pagination->fix_items_per_page(20)->get_data($ads, $page), $filters];
	}

	public function _cat_add()  { return [NULL]; }
	public function _cat_edit($id, $title)
	{
		$c = NeoFrag()->db->select('*')->from('nf_classifieds_categories')->where('id', $id)->row(FALSE);

		if (!$c)
		{
			return NULL;
		}

		$ecrit = NeoFrag()->db	->select('title')
								->from('nf_classifieds_categories_lang')
								->where('category_id', (int) $c['id'])
								->where('lang', (string) $this->config->lang->info()->name)
								->row();

		$lu = NeoFrag()->db	->select('title')
							->from('nf_classifieds_categories_lang')
							->where('category_id', (int) $c['id'])
							->order_by("lang = 'fr' DESC, lang ASC")
							->row();

		// Le nom TEL QU'IL EST ÉCRIT dans la langue de l'administration (vide si rien n'y est encore
		// écrit), et le nom LU pour l'en-tête.
		return [$c + [
			'title'    => is_string($ecrit) ? $ecrit : '',
			'title_lu' => is_string($lu) ? $lu : (is_string($ecrit) ? $ecrit : '')
		]];
	}
	public function _cat_delete($id, $title)
	{
		$c = NeoFrag()->db	->select('c.id', 'cl.title')
							->from('nf_classifieds_categories c')
							->join_lang('nf_classifieds_categories_lang cl', 'category_id', 'c.id', NULL, 'LEFT')
							->where('c.id', $id)
							->row(FALSE);
		return $c ? [$c] : NULL;
	}

	public function _approve($id, $title) { return $this->_ad($id); }
	public function _reject($id, $title)  { return $this->_ad($id); }
	public function _delete($id, $title)  { return $this->_ad($id); }

	private function _ad($id)
	{
		$ad = NeoFrag()->db->select('id', 'title', 'user_id')->from('nf_classifieds')->where('id', $id)->row(FALSE);
		return $ad ? [$ad] : NULL;
	}
}
