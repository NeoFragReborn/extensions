<?php
declare(strict_types=1);
/**
 * https://neofr.ag
 * Boutique — endpoint AJAX d'achat : /ajax/shop/buy/{id}.
 * L'adresse commence par `ajax/` : c'est ce qui fait choisir CE contrôleur. Écrite
 * `shop/ajax/buy/{id}`, elle désignait le contrôleur public, qui n'a pas `_buy` : le bouton
 * « Acheter » recevait un 404 (relevé le 2026-10-04).
 */

namespace NF\Modules\Shop\Controllers;

use NF\NeoFrag\Erreur_SQL;
use NF\NeoFrag\Loadables\Controllers\Module as Controller_Module;

class Ajax extends Controller_Module
{
	public function _buy($id)
	{
		header('Content-Type: application/json');

		if (!$this->user())
		{
			$this->_refus('login');
		}

		// Un achat dépense des points : il exige le jeton de session des actions qui modifient
		// (`csrf_token()`), que la page de la boutique pose dans l'adresse du bouton. Sans lui, une page
		// tierce pouvait faire acheter un membre connecté à son insu (relevé le 2026-10-04).
		if (!$this->csrf_valide())
		{
			$this->_refus('csrf');
		}

		$id      = (int)$id;
		$user_id = (int)$this->user->id;

		$item = $this->db->select('*')->from('nf_shop_items')->join_lang('nf_shop_items_lang il', 'item_id', 'nf_shop_items.id', NULL, 'LEFT')->where('id', $id)->where('active', 1)->row(FALSE);

		if (!$item)
		{
			$this->_refus('not_found');
		}

		$gam = $this->module('gamification');

		// couplage(gamification): facultatif — sans le module, `instanceof` est faux et l'achat est refusé (« unavailable »).
		if (!$gam instanceof \NF\Modules\Gamification\Gamification || !$gam->is_enabled())
		{
			$this->_refus('unavailable');
		}

		$prix = max(0, (int)$item['price']);

		/*
		 * L'achat se fait en UNE transaction, et chaque écriture qui peut manquer est jugée par la base.
		 *
		 * Avant, tout était lu puis réécrit : le solde vérifié puis débité, le stock lu puis remplacé
		 * par « stock - 1 », la possession vérifiée avant le paiement. Deux achats simultanés passaient
		 * tous les deux — deux objets pour un solde qui n'en payait qu'un, un stock qui ne descendait
		 * que d'une unité, un objet « unique » acheté deux fois.
		 */
		$refus = NULL;

		$this->db->transaction();

		try
		{
			$refus = $this->_acheter($user_id, $item, $prix, $gam);

			if ($refus === NULL)
			{
				$this->db->commit();
			}
			else
			{
				$this->db->rollback();
			}
		}
		catch (Erreur_SQL)
		{
			// Déjà au journal. Rien n'est débité, et le membre le lit : la page 500 laissait le bouton revenir sans un mot.
			$this->db->rollback();
			$refus = 'erreur';
		}
		catch (\Throwable $e)
		{
			$this->db->rollback();
			throw $e;
		}

		if ($refus !== NULL)
		{
			$this->_refus($refus, $refus === 'insufficient' ? ['balance' => $gam->get_points($user_id)] : []);
		}

		echo json_encode(['ok' => TRUE, 'balance' => $gam->get_points($user_id)]);
		exit;
	}

	/**
	 * L'achat, dans la transaction de _buy(). Rend la raison du refus, ou NULL quand tout est écrit : ni sortie ni
	 * validation ici.
	 *
	 * @param array<string, mixed> $item
	 */
	private function _acheter(int $user_id, array $item, int $prix, \NF\Modules\Gamification\Gamification $gam): ?string
	{
		$id = (int)$item['id'];

		// 1. Le membre, verrouillé jusqu'à la fin : ses achats simultanés passent l'un après l'autre, gratuits compris —
		//    un objet gratuit ne débite rien, donc ne verrouillait rien, et s'obtenait dix fois (audit du 2026-12-29).
		//    En PREMIÈRE requête : une lecture faite avant figerait une image où l'autre achat n'existe pas.
		$this->db->select('id')->from('nf_user')->where('id', $user_id)->for_update()->row();

		// 2. L'objet peut-il donner quelque chose ? Un grade disparu, ou déjà porté, se payait pour rien.
		if (($refus = $this->_effet_impossible($user_id, $item)) !== NULL)
		{
			return $refus;
		}

		// 3. Le débit, vérifié et fait par la même requête (Gamification::spend_points). Un objet gratuit ne débite rien.
		if ($prix > 0 && !$gam->spend_points($user_id, $prix, $this->lang('Achat boutique : %s', $item['title'])))
		{
			return 'insufficient';
		}

		// 4. Déjà possédé ? Lu APRÈS le verrou : un second achat simultané voit le premier.
		if (!empty($item['unique_per_user']) && !$this->db->from('nf_shop_purchases')->where('user_id', $user_id)->where('item_id', $id)->empty())
		{
			return 'owned';
		}

		// 5. Le stock, s'il est compté (-1 = illimité) : décrémenté par la base, jamais sous zéro.
		if ((int)$item['stock'] >= 0 && !$this->db->where('id', $id)->where('stock >', 0)->update('nf_shop_items', 'stock = stock - 1'))
		{
			return 'stock';
		}

		$this->db->insert('nf_shop_purchases', [
			'user_id'    => $user_id,
			'item_id'    => $id,
			'price_paid' => $prix
		]);

		$this->_apply_effect($user_id, $item, $gam);

		return NULL;
	}

	/**
	 * Pourquoi l'objet ne donnerait rien à ce membre, ou NULL : son groupe ou son nombre de jours est mal saisi, le
	 * groupe a été supprimé depuis (« unavailable »), le membre y est déjà (« owned »).
	 *
	 * @param array<string, mixed> $item
	 */
	private function _effet_impossible(int $user_id, array $item): ?string
	{
		if (!in_array($item['type'], ['group', 'vip'], TRUE))
		{
			return NULL;
		}

		$valeur = (int)$item['payload'];

		if ($valeur <= 0 || ($item['type'] === 'group' && !$this->boutique()->groupe_vendable($valeur)))
		{
			return 'unavailable';
		}

		return $item['type'] === 'group' && !$this->db->from('nf_users_groups')->where('user_id', $user_id)->where('group_id', $valeur)->empty() ? 'owned' : NULL;
	}

	/** Le module, sous son vrai type : `module()` le rend comme un `Module` quelconque. */
	private function boutique(): \NF\Modules\Shop\Shop
	{
		/** @var \NF\Modules\Shop\Shop $shop */
		$shop = $this->module('shop');

		return $shop;
	}

	/**
	 * Refuse l'achat : la raison en JSON, que `shop.js` traduit pour le membre.
	 *
	 * @param array<string, mixed> $plus
	 */
	private function _refus(string $erreur, array $plus = []): never
	{
		echo json_encode(['ok' => FALSE, 'error' => $erreur] + $plus);
		exit;
	}

	/** Applique l'effet de l'item acheté, jugé possible par _effet_impossible(). Grade (groupe) + VIP câblés ; autres = possession enregistrée. */
	private function _apply_effect($user_id, $item, $gam)
	{
		if ($item['type'] === 'group')
		{
			$this->db->insert('nf_users_groups', [
				'user_id'  => $user_id,
				'group_id' => (int)$item['payload']
			]);

			// Le fil d'événements de l'API : le membre a gagné un groupe. Écrit avec l'achat ; ceux qui écoutent
			// l'événement ne sont prévenus qu'une fois l'achat validé.
			// couplage(api): facultatif — sans le module api, `Module::__load` rend NULL et rien n'est inscrit.
			if (($api = \NF\NeoFrag\Addons\Module::__load(\NeoFrag(), ['api'])) instanceof \NF\Modules\Api\Api)
			{
				$api->consigner('user.groups.changed', ['user_id' => (int) $user_id]);
			}

			$this->db->apres_validation(fn () => $this->events->fire('user.groups.changed', ['user_id' => (int) $user_id]));
		}
		else if ($item['type'] === 'vip')
		{
			$gam->grant_vip($user_id, (int)$item['payload'], 'shop');
		}

		// 'cosmetic'/'perk'/'merch' → possession enregistrée (consommée par les fonctionnalités
		// concernées : régie pub, profil, fulfilment merch).
	}
}
