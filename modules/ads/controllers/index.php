<?php
declare(strict_types=1);
/**
 * https://neofr.ag
 * Régie publicitaire — tracking de clic + redirection vers la cible.
 */

namespace NF\Modules\Ads\Controllers;

use NF\NeoFrag\Loadables\Controllers\Module as Controller_Module;

class Index extends Controller_Module
{
	public function _click($id)
	{
		$ad = $this->db->select('url')->from('nf_ads')->where('id', (int)$id)->row(FALSE);

		if (!$ad || !is_valid_url($ad['url']))
		{
			redirect('');
		}

		// Un clic ne compte qu'une fois par jour, par réseau (Rate_Limit::bloc_ip) et par élément : un simple GET
		// répété gonflait le compteur à volonté. La redirection, elle, part à chaque fois (audit du 2026-11-02).
		$limite = new \NF\NeoFrag\Libraries\Rate_Limit($this);
		$cle    = 'clic:ads:'.(int) $id.':ip:'.\NF\NeoFrag\Libraries\Rate_Limit::bloc_ip();

		if ($limite->check($cle)['allowed'])
		{
			$limite->hit($cle, 1, 86400, 86400);
			// Compté par la base, pas relu puis réécrit : deux clics simultanés comptent deux.
			$this->db->execute('UPDATE nf_ads SET clicks = clicks + 1 WHERE id = '.(int) $id);
		}

		nf_quitter_le_site((string) $ad['url']);
	}
}
