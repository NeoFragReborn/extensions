<?php
declare(strict_types=1);
/**
 * https://neofr.ag
 * Module Régie publicitaire — bannières/HTML par emplacement. Masquées pour les
 * membres ayant le perk 'no_ads' (boutique) ou le statut VIP (gamification).
 * Rendu via le widget « ads » (placement configurable) qui appelle render().
 */

namespace NF\Modules\Ads;

use NF\NeoFrag\Addons\Module;

class Ads extends Module
{
	const PERK_NO_ADS = 'no_ads';

	protected function __info()
	{
		return [
			'title'       => $this->lang('Régie publicitaire'),
			'description' => $this->lang('Bannières et blocs HTML par emplacement, masqués pour les membres sans-pub / VIP.'),
			'icon'        => 'fas fa-rectangle-ad',
			'link'        => 'https://neofrag-reborn.xyz',
			'author'      => 'NeoFrag Reborn',
			'license'     => 'LGPLv3 <https://www.gnu.org/licenses/lgpl-3.0.html>',
			// Decouplage du paquet : cf. tools/check-addon-declarations.php.
			'core'        => FALSE,
			'presets'     => [],
			'requires'    => [],
			'version'     => '1.0',
			'admin'       => TRUE,
			'depends'     => ['neofrag' => '1.0.0'],
			'routes'      => [
				'click/{id}'        => '_click',
				'admin'             => 'index',
				'admin/new'         => '_new',
				'admin/edit/{id}'   => '_edit',
				'admin/delete/{id}' => '_delete',
			]
		];
	}

	/** Le membre doit-il être épargné de publicité (perk no_ads ou VIP) ? */
	public function suppressed($user_id)
	{
		$user_id = (int)$user_id;

		if (!$user_id)
		{
			return FALSE;
		}

		if (($gam = \NF\NeoFrag\Addons\Module::__load(\NeoFrag(), ['gamification'])) && $gam->is_vip($user_id))
		{
			return TRUE;
		}

		if (($shop = \NF\NeoFrag\Addons\Module::__load(\NeoFrag(), ['shop'])) && $shop->has_perk($user_id, self::PERK_NO_ADS))
		{
			return TRUE;
		}

		return FALSE;
	}

	/**
	 * La campagne court-elle ? Ses dates se saisissent au JOUR : la fin compte jusqu'au soir (rangée à 00:00, elle arrêtait la
	 * campagne au début de son dernier jour, 2026-12-30).
	 *
	 * @param array<string, mixed> $ad
	 */
	public static function en_cours(array $ad, int $maintenant): bool
	{
		return (empty($ad['starts_at']) || strtotime((string) $ad['starts_at']) <= $maintenant)
			&& (empty($ad['ends_at']) || substr((string) $ad['ends_at'], 0, 10) >= date('Y-m-d', $maintenant));
	}

	/** Rend une publicité pour un emplacement (vide si membre sans-pub/VIP ou aucune pub). */
	public function render($placement)
	{
		$placement = preg_replace('/[^a-z0-9_-]/i', '', (string)$placement) ?: 'sidebar';
		$user_id   = $this->user() ? (int)$this->user->id : 0;

		if ($this->suppressed($user_id))
		{
			return '';
		}

		$ads = $this->db	->select('*')
							->from('nf_ads')
							->join_lang('nf_ads_lang al', 'ad_id', 'nf_ads.id', NULL, 'LEFT')
							->where('placement', $placement)
							->where('active', 1)
							->get(FALSE);

		$now = time();
		$ads = array_values(array_filter($ads, static fn (array $a): bool => self::en_cours($a, $now)));

		if (!$ads)
		{
			return '';
		}

		$ad = $ads[array_rand($ads)];

		// Compté par la base, pas relu puis réécrit : deux affichages simultanés comptent deux (audit du 2026-11-02).
		$this->db->execute('UPDATE nf_ads SET impressions = impressions + 1 WHERE id = '.(int) $ad['id']);

		if ($ad['format'] === 'html')
		{
			// Sur la démonstration, tout visiteur est administrateur : le code d'une publicité, qu'il peut écrire, ne
			// se rend jamais brut — son texte seul, échappé. Ailleurs, il est rendu tel qu'enregistré : codé par le
			// formulaire, il s'affiche aujourd'hui cassé, donc sans danger ; le « réparer » (le décoder) ouvrirait un
			// XSS sur la démo, d'où ce verrou posé d'avance (audit du 2026-11-02).
			if (nf_demo())
			{
				return '<div class="nf-ad nf-ad-html">'.nf_texte(trim(strip_tags(nf_texte_brut((string) $ad['html'])))).'</div>';
			}

			return '<div class="nf-ad nf-ad-html">'.$ad['html'].'</div>';
		}

		// L'image d'une bannière : une adresse au schéma douteux n'est pas rendue (audit du 2026-11-02).
		if (!nf_url_sure(nf_texte_brut((string) $ad['image_url'])))
		{
			return '';
		}

		return '<a class="nf-ad nf-ad-image" href="'.url('ads/click/'.(int)$ad['id']).'" target="_blank" rel="noopener sponsored" title="'.nf_texte($ad['title']).'">'
			.'<img src="'.nf_texte($ad['image_url']).'" alt="'.nf_texte($ad['title']).'" style="max-width:100%;height:auto;" />'
			.'</a>';
	}
}
