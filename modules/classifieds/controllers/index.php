<?php
declare(strict_types=1);
namespace NF\Modules\Classifieds\Controllers;
use NF\NeoFrag\Loadables\Controllers\Module as Controller_Module;
use NF\Modules\Classifieds\Classifieds;

class Index extends Controller_Module
{
	public function index($categories, $ads)
	{
		$this->title($this->lang('Petites annonces'))->icon('fas fa-bullhorn')->breadcrumb();

		return $this->panel()->title($this->lang('Petites annonces'), 'fas fa-bullhorn')->body(
			$this->_toolbar(NULL).$this->_aside($categories, 0).$this->_grid($ads).$this->module->pagination->get_pagination()
		);
	}

	public function _category($cat, $categories, $ads)
	{
		// La rubrique annoncée dans les langues où son nom est écrit, chacune à l'adresse de SON nom (m33).
		nf_seo_traduit_contenu('nf_classifieds_categories_lang', 'category_id', (int) $cat['id']);

		$this->title($cat['title'])->icon('fas fa-bullhorn')->breadcrumb();

		return $this->panel()->title($cat['title'], 'fas fa-folder-open')->body(
			$this->_toolbar(NULL).$this->_aside($categories, (int)$cat['id']).$this->_grid($ads).$this->module->pagination->get_pagination()
		);
	}

	public function _show($ad)
	{
		// Une annonce n'a pas de langue à elle : sa canonique est dans la langue première du site.
		nf_seo_sans_langue();

		$this->title($ad['title'])->icon('fas fa-bullhorn')->breadcrumb();

		$is_owner = $this->user() && (int)$this->user->id === (int)$ad['user_id'];
		$slug     = url_title($ad['title']);

		$body  = '<div class="nf-classified-detail">';

		if (($image = self::image_sure((string) ($ad['image'] ?? ''))) !== '')
		{
			$body .= '<div class="mb-3 text-center"><img src="'.nf_texte($image).'" alt="'.nf_texte($ad['title']).'" class="img-fluid rounded" style="max-height:360px;"></div>';
		}

		$body .= '<div class="d-flex flex-wrap align-items-center mb-2" style="gap:8px;">';
		$body .= Classifieds::type_label($ad['ad_type']);
		$body .= '<span class="ms-auto" style="font-size:1.25rem;">'.Classifieds::format_price($ad['price'], $this).'</span>';
		$body .= '</div>';

		$body .= '<div class="text-muted small mb-3">';
		$author = $ad['author_id'] ? $this->user->link($ad['author_id'], $ad['author']) : '<i>'.$this->lang('Anonyme').'</i>';
		$body  .= $this->lang('Déposée par %s', $author).' · '.nf_date($ad['created_ts']);
		$body  .= ' · <i class="fas fa-folder"></i> '.nf_texte($ad['cat_title']);
		$body  .= ' · <i class="fas fa-eye"></i> '.(int)$ad['views'];
		if ($ad['status'] !== 'published')
		{
			$body .= ' · '.Classifieds::status_label($ad['status']);
		}
		$body .= '</div>';

		$body .= '<div class="card mb-3"><div class="card-body">'.nl2br(nf_texte($ad['description'])).'</div></div>';

		// Signaler une annonce publiée (2026-10-09 : les petites annonces n'avaient pas de bouton).
		if ($ad['status'] === 'published' && ($moderation = $this->module('moderation')) instanceof \NF\Modules\Moderation\Moderation)
		{
			$body .= '<div class="text-end mb-2">'.$moderation->report_button('classified', (int) $ad['id'], url('classifieds/'.$ad['id'].'/'.$slug), NULL, $ad['author_id'] ? (int) $ad['author_id'] : NULL).'</div>';
		}

		// Contact vendeur
		if (!empty($ad['contact']))
		{
			$body .= '<div class="alert alert-light"><i class="fas fa-address-card"></i> '.nf_texte($ad['contact']).'</div>';
		}

		if ($is_owner)
		{
			$body .= '<div class="btn-group">';
			$body .= '<a class="btn btn-outline-primary" href="'.url('classifieds/'.$ad['id'].'/'.$slug.'/edit').'"><i class="fas fa-pen"></i> '.$this->lang('Modifier').'</a>';
			if ($ad['status'] === 'published')
			{
				$body .= '<a class="btn btn-outline-secondary" href="'.$this->csrf_url('classifieds/'.$ad['id'].'/'.$slug.'/close').'" data-confirm="'.nf_texte($this->lang('Clôturer cette annonce ?')).'"><i class="fas fa-check"></i> '.$this->lang('Clôturer').'</a>';
			}
			$body .= '</div>';
		}
		else if ($ad['status'] === 'published' && $ad['author_id'])
		{
			if ($this->user())
			{
				// Le jeton de session part avec le message, et le visiteur sait par où il passe : la messagerie du
				// site, ou un courriel qui donne son adresse au vendeur pour qu'il réponde (audit du 2026-11-02).
				$body .= '<form method="post" action="'.url('classifieds/'.$ad['id'].'/'.$slug.'/contact').'">';
				$body .= '<input type="hidden" name="_" value="'.$this->csrf_token().'">';
				$body .= '<div class="nf-field"><label><i class="fas fa-envelope"></i> '.$this->lang('Contacter le vendeur').'</label>';
				$body .= '<textarea name="message" class="form-control" rows="3" maxlength="2000" required placeholder="'.nf_texte($this->lang('Votre message au vendeur…')).'"></textarea>';
				$body .= '<small class="form-text text-muted">'.($this->_messagerie() ? $this->lang('Ton message part dans la messagerie du site : la conversation avec le vendeur s’y poursuit.') : $this->lang('Le vendeur recevra ton message par e-mail, avec ton adresse pour te répondre.')).'</small></div>';
				$body .= '<button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> '.$this->lang('Envoyer').'</button>';
				$body .= '</form>';
			}
			else
			{
				$body .= '<div class="alert alert-info">'.$this->lang('Connecte-toi pour contacter le vendeur.').'</div>';
			}
		}

		$body .= '</div>';

		return $this->panel()->title($ad['title'], 'fas fa-bullhorn')->body($body);
	}

	public function _new($cats)
	{
		return $this->_form(NULL, $cats);
	}

	public function _edit($ad, $cats)
	{
		return $this->_form($ad, $cats);
	}

	protected function _form($ad, $cats)
	{
		$is_new = $ad === NULL;
		$this->title($is_new ? $this->lang('Déposer une annonce') : $this->lang('Modifier l’annonce'))->icon('fas fa-bullhorn')->breadcrumb();

		if ($bloque = $this->moderation->is_blocked_for((int) $this->user->id, 'classifieds.write'))
		{
			return $this->moderation->panneau($bloque, (string) ($is_new ? $this->lang('Déposer une annonce') : $this->lang('Modifier l’annonce')), 'fas fa-bullhorn');
		}

		$this->form()
			 ->add_rules([
				'category_id' => ['label' => $this->lang('Catégorie'), 'type' => 'select', 'values' => $cats, 'value' => $is_new ? key($cats) : $ad['category_id'], 'rules' => 'required'],
				'ad_type'     => ['label' => $this->lang('Type'), 'type' => 'select', 'values' => ['offer' => $this->lang('Offre (je vends / propose)'), 'request' => $this->lang('Recherche (je cherche)')], 'value' => $is_new ? 'offer' : $ad['ad_type'], 'rules' => 'required'],
				'title'       => ['label' => $this->lang('Titre'), 'type' => 'text', 'value' => $is_new ? '' : $ad['title'], 'rules' => 'required'],
				'price'       => ['label' => $this->lang('Prix (€)'), 'type' => 'text', 'value' => ($is_new || $ad['price'] === NULL) ? '' : (float)$ad['price'], 'description' => $this->lang('Laisser vide pour « à débattre », 0 pour gratuit.')],
				'description' => ['label' => $this->lang('Description'), 'type' => 'textarea', 'value' => $is_new ? '' : $ad['description'], 'rules' => 'required'],
				'image'       => ['label' => $this->lang('Image (URL)'), 'type' => 'text', 'value' => $is_new ? '' : $ad['image'], 'description' => $this->lang('Lien direct vers une image (optionnel).')],
				'contact'     => ['label' => $this->lang('Contact (optionnel)'), 'type' => 'text', 'value' => $is_new ? '' : $ad['contact'], 'description' => $this->lang('Discord, email… À défaut, les membres pourront te contacter via le site.')]
			 ])
			 ->add_submit($is_new ? $this->lang('Publier') : $this->lang('Enregistrer'), $is_new ? 'fas fa-bullhorn' : 'fas fa-check');

		// L'adresse de l'image n'est pas un lien publié (elle s'affiche comme image) ; le contact, le titre et la description, si.
		$refus = NULL;

		if ($this->form()->is_valid($post) && !($refus = $this->moderation->lien_refuse((int) $this->user->id, $post['title'], $post['description'], $post['contact'] ?? NULL)))
		{
			// Une adresse http(s) bien formée, ou rien (audit du 2026-11-02 : la seule vérification du schéma laissait
			// passer apostrophes et parenthèses, qui sortaient du `url('…')` de la grille).
			$image = trim((string)($post['image'] ?? ''));
			if ($image !== '' && self::image_sure($image) === '')
			{
				$image = '';
			}

			$price_raw = trim((string)($post['price'] ?? ''));
			$price     = $price_raw === '' ? NULL : max(0, (float)str_replace(',', '.', $price_raw));

			$data = [
				'category_id' => (int)$post['category_id'],
				'ad_type'     => in_array($post['ad_type'], ['offer', 'request'], TRUE) ? $post['ad_type'] : 'offer',
				'title'       => $post['title'],
				'description' => $post['description'],
				'price'       => $price,
				'image'       => $image,
				'contact'     => trim((string)($post['contact'] ?? ''))
			];

			if ($is_new)
			{
				$moderation       = !empty($this->config->classifieds_moderation);
				$data['user_id']  = (int)$this->user->id;
				$data['status']   = $moderation ? 'pending' : 'published';
				$id = (int) NeoFrag()->db->insert('nf_classifieds', $data);

				if ($id)
				{
					notify($moderation ? $this->lang('Annonce envoyée, en attente de validation.') : $this->lang('Annonce publiée.'));
					redirect('classifieds/'.$id.'/'.url_title($post['title']));
				}
			}
			else
			{
				// Sous modération, une annonce modifiée y repasse : validée anodine, elle se réécrivait en arnaque et restait
				// publiée (audit du 2026-11-02). De même une annonce clôturée, que tout le monde lit encore, et une annonce refusée,
				// que son auteur corrige pour la représenter (2026-12-30).
				if (!empty($this->config->classifieds_moderation) && in_array($ad['status'] ?? '', ['published', 'closed', 'rejected'], TRUE))
				{
					$data['status'] = 'pending';
				}

				// Zéro ligne : enregistrée sans rien changer. NULL : refusée par la base.
				if (NeoFrag()->db->where('id', $ad['id'])->update('nf_classifieds', $data) !== NULL)
				{
					notify(($data['status'] ?? '') === 'pending' ? $this->lang('Annonce envoyée, en attente de validation.') : $this->lang('Annonce modifiée.'));
					redirect('classifieds/'.$ad['id'].'/'.url_title($post['title']));
				}
			}

			// Refusée par la base (un titre trop long…) : l'écran disait « publiée », et menait à une annonce introuvable.
			$this->form()->error($this->lang('L’enregistrement a échoué. Vérifie la longueur des textes, puis réessaie.'), 'title');
		}
		else if ($refus)
		{
			$this->form()->error($refus['message'], 'description');
		}

		$avis = !$is_new && ($ad['status'] ?? '') === 'closed' && !empty($this->config->classifieds_moderation)
			? '<div class="alert alert-info">'.$this->lang('Cette annonce est clôturée. Si tu l’enregistres, elle repart en validation : une fois validée, elle sera de nouveau publiée.').'</div>'
			: '';

		return $this->row($this->col($this->panel()->heading()->body($avis.$this->form()->display()))->size('col-12'));
	}

	public function _close($ad)
	{
		// Un lien d'action : il porte le jeton de session, sans quoi un lien piégé clôturait l'annonce.
		$this->check_csrf('classifieds/'.$ad['id'].'/'.url_title($ad['title']));

		// Le statut est relu par la base : refusée entre-temps par l'administration, elle ne redevient pas visible.
		if (NeoFrag()->db->where('id', $ad['id'])->where('status', 'published')->update('nf_classifieds', ['status' => 'closed']))
		{
			notify($this->lang('Annonce clôturée.'));
		}

		redirect('classifieds/'.$ad['id'].'/'.url_title($ad['title']));
	}

	/**
	 * « Contacter le vendeur ». Le message était jeté : seule une notification « X s'intéresse à ton annonce » partait,
	 * sans le texte, et rien ne bornait le nombre d'envois (audit du 2026-11-02). Il part désormais pour de bon : dans
	 * la messagerie du site (une conversation directe par annonce, reprise si elle existe), ou, sans elle, par
	 * courriel au vendeur, l'acheteur en adresse de réponse. Jeton de session, sanctions, liens et débit (cinq
	 * messages par heure et par membre) passent avant.
	 */
	public function _contact($ad)
	{
		$slug   = url_title($ad['title']);
		$retour = 'classifieds/'.$ad['id'].'/'.$slug;
		$moi    = (int) $this->user->id;

		$this->exiger_post();
		$this->check_csrf($retour);

		$message = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 2000);

		if ($message === '')
		{
			notify($this->lang('Message vide.'), 'danger');
			redirect($retour);
		}

		if ((int) $ad['user_id'] === $moi)
		{
			redirect($retour);
		}

		$messagerie = $this->_messagerie();

		if ($bloque = $this->moderation->is_blocked_for($moi, 'classifieds.write')
			?: ($messagerie ? $this->moderation->is_blocked_for($moi, 'talks.write') : NULL)
			?: $this->moderation->lien_refuse($moi, $message))
		{
			notify($bloque['message'], 'danger');
			redirect($retour);
		}

		$limite = new \NF\NeoFrag\Libraries\Rate_Limit($this);
		$cle    = 'classifieds_contact:user:'.$moi;
		$verif  = $limite->check($cle);

		if (!$verif['allowed'])
		{
			notify($this->lang('Trop de messages récents. Réessaye dans %d minute(s).', (int) ceil($verif['retry_after'] / 60)), 'danger');
			redirect($retour);
		}

		$limite->hit($cle, 5, 3600, 3600);

		// Un membre sous shadow ban croit son message parti ; rien ne quitte le site.
		if (!$this->moderation->est_masque($moi))
		{
			$adresse = $messagerie ? $this->_par_la_messagerie($messagerie, $ad, $message) : '';

			// Rien n'est confirmé qui ne soit parti : l'acheteur lisait « Message envoyé » alors que son texte était perdu
			// (2026-12-29).
			if ($adresse === '' && !$this->_par_courriel($ad, $message))
			{
				notify($this->lang('Ton message n’a pas pu être transmis au vendeur.'), 'danger');
				redirect($retour);
			}

			if ($notifications = $this->module('notifications'))
			{
				$notifications->push(
					(int)$ad['user_id'],
					'classifieds-contact',
					$this->lang('%s s’intéresse à ton annonce « %s »', $this->user->username, $ad['title']),
					$adresse ?: $retour,
					$moi
				);
			}
		}

		notify($this->lang('Message envoyé au vendeur.'));
		redirect($retour);
	}

	/**
	 * La messagerie du site (module talks), si elle est là, allumée, et ouverte à celui qui écrit : sans le droit « Créer une
	 * conversation », son message part par courriel, et le formulaire le lui dit.
	 */
	private function _messagerie(): ?\NF\NeoFrag\Addons\Module
	{
		$talks = $this->module('talks');

		return $talks instanceof \NF\NeoFrag\Addons\Module && $talks->is_enabled() && $this->access('talks', 'create_conversation') ? $talks : NULL;
	}

	/**
	 * Le message dans une conversation directe acheteur ↔ vendeur, nommée d'après l'annonce : reprise si les deux y
	 * sont encore, ouverte sinon (même usage que la réponse à une candidature, modules/recruits). Les avis et
	 * courriels de la messagerie suivent ses propres préférences. Rend l'adresse de la conversation.
	 */
	private function _par_la_messagerie(\NF\NeoFrag\Addons\Module $talks, array $ad, string $message): string
	{
		$moi     = (int) $this->user->id;
		$vendeur = (int) $ad['user_id'];
		$nom     = mb_substr((string) $this->lang('Annonce : %s', $ad['title']), 0, 150);

		try
		{
			$talk_id = (int) $this->db	->select('t.talk_id')
										->from('nf_talks t')
										->join('nf_talks_participants a', 'a.talk_id = t.talk_id AND a.deleted_at IS NULL AND a.user_id = '.$moi)
										->join('nf_talks_participants b', 'b.talk_id = t.talk_id AND b.deleted_at IS NULL AND b.user_id = '.$vendeur)
										->where('t.type', 'direct')
										->where('t.name', $nom)
										->where('t.deleted_at IS NULL')
										->row();

			if (!$talk_id)
			{
				$talk_id = (int) $talks->model()->create_conversation($moi, 'direct', $nom, '', [$vendeur]);
			}

			if ($talk_id && $talks->model()->send_message($talk_id, $moi, $message))
			{
				return 'talks/'.$talk_id.'/'.url_title($nom);
			}
		}
		catch (\Throwable $e)
		{
			trigger_error('classifieds : message au vendeur non transmis par la messagerie ('.$e->getMessage().')', E_USER_WARNING);
		}

		return '';
	}

	/**
	 * Sans messagerie : un courriel au vendeur, dans sa langue, s'il en veut pour ce type d'avis. L'expéditeur reste
	 * l'adresse du site ; l'acheteur est en adresse de réponse (même règle que modules/contact), et le formulaire
	 * l'a prévenu. Le texte est échappé : il part tel qu'écrit, sans balise. FAUX si rien n'est parti.
	 */
	private function _par_courriel(array $ad, string $message): bool
	{
		$vendeur = (int) $ad['user_id'];
		$compte  = $this->db->select('email', 'username')->from('nf_user')->where('id', $vendeur)->where('deleted', '0')->row(FALSE);

		if (empty($compte['email']) || (($notifications = $this->module('notifications')) && !$notifications->veut($vendeur, 'classifieds-contact', 'email')))
		{
			return FALSE;
		}

		$acheteur = (string) $this->user->username;
		$titre    = nf_texte_brut($ad['title']);
		$lien     = absolute_url('classifieds/'.$ad['id'].'/'.url_title($ad['title']));

		try
		{
			// Un acheteur inscrit par un service n'a pas forcément d'adresse : le vendeur le retrouve par l'annonce et son pseudo.
			if ((string) $this->user->email !== '')
			{
				$this->email->reply_to((string) $this->user->email, $acheteur);
			}

			return (bool) nf_dans_la_langue_du_membre($vendeur, fn () => $this->email
				->to((string) $compte['email'])
				->subject((string) $this->lang('Ton annonce « %s »', $titre))
				->message('default', [
					'content' => '<p>'.nf_texte($this->lang('%s t’écrit au sujet de ton annonce « %s » :', $acheteur, $titre)).'</p>'
						.'<p>'.nl2br(nf_texte($message)).'</p>'
						.'<p><a href="'.nf_texte($lien).'">'.nf_texte($lien).'</a></p>'
				])
				->send());
		}
		catch (\Throwable $e)
		{
			trigger_error('classifieds : courriel au vendeur non envoyé ('.$e->getMessage().')', E_USER_WARNING);
		}

		return FALSE;
	}

	/**
	 * L'adresse d'une image d'annonce, ou '' si elle n'est pas sûre : http(s), bien formée, sans apostrophe,
	 * guillemet, parenthèse, antislash, chevron ni espace — rien qui puisse sortir d'un attribut ou d'un `url()`
	 * CSS. La valeur est lue décodée : un formulaire la range codée (audit du 2026-11-02).
	 */
	public static function image_sure(string $adresse): string
	{
		$adresse = trim(nf_texte_brut($adresse));

		if ($adresse === '' || !preg_match('#^https?://#i', $adresse) || preg_match('#[\s\'"()<>\x5c]#', $adresse)
			|| filter_var($adresse, FILTER_VALIDATE_URL) === FALSE)
		{
			return '';
		}

		return $adresse;
	}

	protected function _toolbar($active)
	{
		$btn = '';
		if ($this->user())
		{
			$btn = '<a class="btn btn-primary mb-3" href="'.url('classifieds/new').'"><i class="fas fa-plus"></i> '.$this->lang('Déposer une annonce').'</a>';
		}
		return $btn;
	}

	protected function _aside($categories, $active)
	{
		$out  = '<div class="nf-classified-cats mb-3"><div class="list-group list-group-horizontal flex-wrap" style="gap:6px;">';
		$out .= '<a class="list-group-item list-group-item-action'.($active === 0 ? ' active' : '').'" href="'.url('classifieds').'">'.$this->lang('Toutes').'</a>';
		foreach ($categories as $c)
		{
			$out .= '<a class="list-group-item list-group-item-action'.($active === (int)$c['id'] ? ' active' : '').'" href="'.url('classifieds/category/'.$c['id'].'/'.url_title($c['title'])).'">'
				.nf_texte($c['title']).' <span class="badge text-bg-light">'.(int)$c['nb'].'</span></a>';
		}
		$out .= '</div></div>';
		return $out;
	}

	protected function _grid($ads)
	{
		if (empty($ads))
		{
			return '<div class="alert alert-info text-center">'.$this->lang('Aucune annonce pour le moment.').'</div>';
		}

		$out = '<div class="nf-card-grid">';
		foreach ($ads as $a)
		{
			$slug = url_title($a['title']);
			$out .= '<div class="nf-content-card">';
			// L'image en `<img src>` : posée dans un `style` (url('…')), une apostrophe de l'adresse y injectait du
			// CSS — le codage HTML est défait avant que le navigateur lise le style (audit du 2026-11-02).
			if (($image = self::image_sure((string) ($a['image'] ?? ''))) !== '')
			{
				$out .= '<a href="'.url('classifieds/'.$a['id'].'/'.$slug).'"><img src="'.nf_texte($image).'" alt="" loading="lazy" style="display:block;width:100%;height:140px;object-fit:cover;background:#0001;border-radius:6px;margin-bottom:8px;"></a>';
			}
			$out .= '<div class="nf-content-card-head">';
			$out .= '<div class="nf-content-card-title"><a href="'.url('classifieds/'.$a['id'].'/'.$slug).'">'.nf_texte($a['title']).'</a></div>';
			$out .= Classifieds::type_label($a['ad_type']);
			$out .= '</div>';
			$out .= '<div class="nf-content-card-meta">';
			$out .= '<span>'.Classifieds::format_price($a['price'], $this).'</span>';
			$out .= '<span><i class="fas fa-folder"></i> '.nf_texte($a['cat_title']).'</span>';
			$out .= '</div>';
			$out .= '<div class="nf-content-card-foot">';
			$author = $a['author_id'] ? $this->user->link($a['author_id'], $a['author']) : '<i>'.$this->lang('Anonyme').'</i>';
			$out .= '<small class="text-muted">'.$author.' · '.nf_date($a['created_ts']).'</small>';
			$out .= '<span class="nf-content-card-spacer"></span>';
			$out .= '<small class="text-muted"><i class="fas fa-eye"></i> '.(int)$a['views'].'</small>';
			$out .= '</div>';
			$out .= '</div>';
		}
		$out .= '</div>';
		return $out;
	}
}
