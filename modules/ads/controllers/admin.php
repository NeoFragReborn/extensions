<?php
declare(strict_types=1);
/**
 * https://neofr.ag
 * Régie publicitaire — administration des annonces (CRUD).
 */

namespace NF\Modules\Ads\Controllers;

use NF\NeoFrag\Loadables\Controllers\Module as Controller_Module;

class Admin extends Controller_Module
{
	public function index()
	{
		$this->subtitle($this->lang('Annonces'))->icon('fas fa-rectangle-ad');
		$nouveau = $this->admin_create('admin/ads/new', $this->lang('Nouvelle annonce'));

		$ads = $this->db	->select('*')
							->from('nf_ads')
							->join_lang('nf_ads_lang al', 'ad_id', 'nf_ads.id', NULL, 'LEFT')
							->order_by('placement', 'position', 'id')
							->get(FALSE);

		if (!$ads)
		{
			return $this->admin_card('fas fa-rectangle-ad', $this->lang('Régie publicitaire'), $this->admin_empty('fas fa-rectangle-ad', $this->lang('Aucune annonce.')), '', $nouveau);
		}

		$rows = '';
		foreach ($ads as $a)
		{
			$rows .= '<tr>'
				.'<td>'.nf_texte($a['title']).'</td>'
				.'<td><code>'.nf_texte($a['placement']).'</code></td>'
				.'<td>'.nf_texte($a['format']).'</td>'
				.'<td class="text-center">'.(!empty($a['active']) ? '<span class="badge text-bg-success">'.$this->lang('Active').'</span>' : '<span class="badge text-bg-secondary">'.$this->lang('Inactive').'</span>').'</td>'
				.'<td class="text-end">'.(int)$a['impressions'].' / '.(int)$a['clicks'].'</td>'
				.'<td class="text-end">'
					.'<a class="btn btn-sm btn-outline-secondary" href="'.url('admin/ads/edit/'.(int)$a['id']).'"><i class="fas fa-pen"></i></a> '
					.'<a class="btn btn-sm btn-outline-danger" href="'.$this->csrf_url('admin/ads/delete/'.(int)$a['id']).'" data-confirm="'.nf_texte($this->lang('Supprimer cette annonce ?')).'"><i class="far fa-trash-alt"></i></a>'
				.'</td>'
				.'</tr>';
		}

		$body = '<div class="table-responsive"><table class="table table-hover"><thead><tr>'
			.'<th>'.$this->lang('Titre').'</th><th>'.$this->lang('Emplacement').'</th><th>'.$this->lang('Format').'</th>'
			.'<th class="text-center">'.$this->lang('Statut').'</th><th class="text-end">'.$this->lang('Vues / Clics').'</th><th></th>'
			.'</tr></thead><tbody>'.$rows.'</tbody></table></div>';

		return $this->admin_card('fas fa-rectangle-ad', $this->lang('Régie publicitaire'), $body, count($ads).' '.$this->lang('annonce|annonces', count($ads)), $nouveau);
	}

	public function _new()
	{
		return $this->_form(NULL);
	}

	public function _edit($id)
	{
		return $this->_form((int)$id);
	}

	private function _form($id)
	{
		$ad = $id ? $this->db->select('*')->from('nf_ads')->where('id', $id)->row(FALSE) : NULL;

		if ($id && !$ad)
		{
			$this->error(404);
			return;
		}

		$langue = (string) $this->config->lang->info()->name;

		if ($ad)
		{
			// Le titre TEL QU'IL EST ÉCRIT dans la langue de l'administration, vide si rien n'y est encore écrit
			// (m32, 2026-10-15) : on traduit une annonce en changeant de langue.
			$titre       = $this->db->select('title')->from('nf_ads_lang')->where('ad_id', $id)->where('lang', $langue)->row();
			$ad['title'] = is_string($titre) ? $titre : '';
		}

		$this->subtitle($id ? $this->lang('Modifier l\'annonce') : $this->lang('Nouvelle annonce'))->icon('fas fa-rectangle-ad');
		$this->breadcrumb($this->lang('Régie publicitaire'), 'admin/ads');

		$form = $this->form()
			->add_rules([
				'title'     => ['label' => $this->lang('Titre'),       'value' => $ad['title'] ?? '',           'rules' => 'required',
				                'description' => $this->lang('Écrit pour %s. Change la langue de l\'administration pour traduire cette annonce ; les autres langues gardent leur texte.', $this->config->lang->info()->title)],
				'placement' => ['label' => $this->lang('Emplacement (slot du widget)'), 'value' => $ad['placement'] ?? 'sidebar', 'rules' => 'required', 'description' => $this->lang('Doit correspondre au champ « Emplacement » du widget Publicité (ex. sidebar, footer, header).')],
				'format'    => ['label' => $this->lang('Format'),      'value' => $ad['format'] ?? 'image',     'type'  => 'select', 'values' => ['image' => $this->lang('Image (bannière)'), 'html' => $this->lang('HTML / AdSense')]],
				'image_url' => ['label' => $this->lang('URL de l\'image'), 'value' => $ad['image_url'] ?? '',   'description' => $this->lang('Format image : URL de la bannière.')],
				'url'       => ['label' => $this->lang('URL cible'),   'value' => $ad['url'] ?? '',             'description' => $this->lang('Format image : lien au clic.')],
				'html'      => ['label' => $this->lang('Code HTML'),   'value' => $ad['html'] ?? '',            'type'  => 'textarea', 'description' => $this->lang('Format HTML : code de la régie (AdSense…).')],
				'starts_at' => ['label' => $this->lang('Début (optionnel)'), 'value' => $ad['starts_at'] ?? '', 'type' => 'date', 'size' => 'col-4'],
				'ends_at'   => ['label' => $this->lang('Fin (optionnel)'),   'value' => $ad['ends_at'] ?? '',   'type' => 'date', 'size' => 'col-4'],
				'position'  => ['label' => $this->lang('Position'),    'value' => $ad['position'] ?? 0,         'type'  => 'number', 'size' => 'col-3'],
				'active'    => ['type' => 'checkbox', 'checked' => ['on' => $ad === NULL ? TRUE : !empty($ad['active'])], 'values' => ['on' => $this->lang('Active')]],
			])
			->add_submit($this->lang('Enregistrer'))
			->save();

		// Sur la démonstration, le format HTML se refuse : tout visiteur y est administrateur, et son code partirait
		// chez tous les autres. Une publicité HTML déjà là (celle de l'instantané) garde son code, que le visiteur
		// ne peut pas réécrire (audit du 2026-11-02).
		$html_refuse = FALSE;

		if ($form->is_valid($post) && !($html_refuse = nf_demo() && ($post['format'] ?? '') === 'html' && ($ad['format'] ?? '') !== 'html'))
		{
			$data = [
				'placement' => preg_replace('/[^a-z0-9_-]/i', '', $post['placement']) ?: 'sidebar',
				'format'    => in_array($post['format'], ['image', 'html'], TRUE) ? $post['format'] : 'image',
				'image_url' => $post['image_url'],
				'url'       => $post['url'],
				'html'      => nf_demo() ? (string) ($ad['html'] ?? '') : $post['html'],
				'starts_at' => $post['starts_at'] ?: NULL,
				'ends_at'   => $post['ends_at'] ?: NULL,
				'position'  => (int)$post['position'],
				'active'    => in_array('on', (array)$post['active']) ? 1 : 0,
			];

			$nouvelle = !$id;

			// L'annonce et son titre, ou rien : un titre trop long laissait une annonce en ligne, sans titre.
			$ecrite = $this->_ensemble(function() use ($nouvelle, $id, $data, $langue, $post): void {
				$annonce = $nouvelle ? (int) $this->db->insert('nf_ads', $data) : $id;

				if (!$nouvelle)
				{
					$this->db->where('id', $id)->update('nf_ads', $data);
				}

				// `ecrire_lang` CRÉE la ligne quand elle manque (leçon de m30).
				$this->db->ecrire_lang('nf_ads_lang', ['ad_id' => $annonce, 'lang' => $langue], ['title' => $post['title']]);
			});

			if ($ecrite)
			{
				notify($nouvelle ? $this->lang('Annonce créée') : $this->lang('Annonce modifiée'));
				redirect('admin/ads');
			}

			$form->error($this->lang('L’enregistrement a échoué. Vérifie la longueur des textes, puis réessaie.'), 'title');
		}
		else if ($html_refuse)
		{
			$form->error($this->lang('Le format HTML est désactivé sur le site de démonstration : choisis le format Image.'), 'format');
		}

		return $this->admin_card('fas fa-rectangle-ad', $id ? $this->lang('Modifier l\'annonce') : $this->lang('Nouvelle annonce'), $form->display());
	}

	public function _delete($id)
	{
		$this->check_csrf('admin/ads');

		$this->db->where('id', (int)$id)->delete('nf_ads');
		notify($this->lang('Annonce supprimée'));
		redirect('admin/ads');
	}
}
