<?php
declare(strict_types=1);
namespace NF\Modules\Surveys\Controllers;
use NF\NeoFrag\Erreur_SQL;
use NF\NeoFrag\Loadables\Controllers\Module as Controller_Module;
use NF\Modules\Surveys\Surveys;

class Index extends Controller_Module
{
	public function index($surveys)
	{
		$this->title($this->lang('Sondages'))->icon('fas fa-poll')->breadcrumb();

		if (empty($surveys))
		{
			$body = '<div class="alert alert-info text-center">'.$this->lang('Aucun sondage pour le moment.').'</div>';
		}
		else
		{
			// Le total des votes est un résultat : il suit la même règle que la page du sondage
			// (Surveys::resultats_visibles). Il s'affichait toujours, y compris pour « Jamais ».
			$votes        = Surveys::sondages_votes();
			$gestionnaire = ($module = $this->module('surveys')) && $module->is_authorized();

			$body = '<div class="list-group">';
			foreach ($surveys as $s)
			{
				$closed = $s['closed_at'] && strtotime($s['closed_at']) <= time();
				$status = $closed ? '<span class="badge text-bg-secondary ms-2">'.$this->lang('Fermé').'</span>' : '';
				$total = (int)$s['total_votes'];
				$visible = Surveys::resultats_visibles((string) $s['show_results'], isset($votes[(int) $s['id']]), (bool) $closed, (bool) $gestionnaire);
				$body .= '<a href="'.url('surveys/'.$s['id'].'/'.url_title($s['title'])).'" class="list-group-item list-group-item-action">';
				$body .= '<div class="d-flex justify-content-between">';
				$body .= '<strong>'.nf_texte($s['title']).$status.'</strong>';
				$body .= $visible ? '<small class="text-muted">'.$this->lang('%d vote|%d votes', $total, $total).'</small>' : '';
				$body .= '</div>';
				if (!empty($s['description']))
				{
					$body .= '<small class="text-muted">'.nf_texte($s['description']).'</small>';
				}
				$body .= '</a>';
			}
			$body .= '</div>';
		}

		return $this->panel()->title($this->lang('Sondages'), 'fas fa-poll')->body($body);
	}

	public function _show($survey, $options, $user_voted)
	{
		// Annoncé dans les langues où il est écrit, chacune à l'adresse de son titre (m33).
		nf_seo_traduit_contenu('nf_surveys_lang', 'survey_id', (int) $survey['id']);

		$this->title($survey['title'])->icon('fas fa-poll')->breadcrumb();

		$closed       = $survey['closed_at'] && strtotime($survey['closed_at']) <= time();
		$gestionnaire = ($module = $this->module('surveys')) && $module->is_authorized();
		$show_results = Surveys::resultats_visibles((string) $survey['show_results'], (bool) $user_voted, (bool) $closed, (bool) $gestionnaire);
		$public       = Surveys::resultats_visibles((string) $survey['show_results'], (bool) $user_voted, (bool) $closed);

		$total = 0;
		foreach ($options as $o) { $total += (int)$o['votes']; }

		$body = '';
		if (!empty($survey['description']))
		{
			$body .= '<p>'.nf_texte($survey['description']).'</p>';
		}

		if ($show_results)
		{
			$results_label = $this->lang('Résultats — %d vote(s) au total', $total);
			if ($closed) $results_label .= ' — '.$this->lang('sondage fermé');
			// Un gestionnaire voit des résultats que le réglage cache aux autres : il doit le savoir.
			if (!$public) $results_label .= ' — '.$this->lang('visibles par les gestionnaires seulement');
			$body .= '<div class="mb-2"><small class="text-muted">'.$results_label.'</small></div>';
			foreach ($options as $o)
			{
				$pct = $total > 0 ? round((int)$o['votes'] / $total * 100, 1) : 0;
				$body .= '<div class="mb-2">'
					.'<div class="d-flex justify-content-between"><span>'.nf_texte($o['label']).'</span><span><strong>'.$pct.'%</strong> ('.(int)$o['votes'].')</span></div>'
					.'<div class="progress" style="height:8px"><div class="progress-bar" role="progressbar" style="width:'.$pct.'%"></div></div>'
					.'</div>';
			}
			// Voir les résultats n'empêche pas de voter : le formulaire suit. Un simple lien le remplaçait, qui n'envoyait
			// aucune réponse — personne ne votait à un sondage aux résultats « toujours visibles » (2026-12-29).
			if (!$closed && !$user_voted)
			{
				$body .= '<hr>'.($this->user() ? $this->_formulaire_de_vote($survey, $options) : $this->_invitation_a_se_connecter());
			}
		}
		else if ($user_voted || $closed)
		{
			// Résultats cachés à un visiteur qui ne peut plus voter : lui dire pourquoi, plutôt que de
			// lui resservir un formulaire que le vote refusera (« Tu as déjà voté », sondage fermé).
			$body .= '<div class="alert alert-info">'
				.($user_voted ? $this->lang('Ton vote est enregistré.').' ' : '')
				.($closed ? $this->lang('Ce sondage est fermé.').' ' : '')
				.($survey['show_results'] === 'closed' && !$closed
					? $this->lang('Les résultats seront visibles à la fermeture du sondage.')
					: $this->lang('Les résultats de ce sondage ne sont pas publics.'))
				.'</div>';
		}
		else if (!$this->user())
		{
			// Seul un membre connecté vote : le visiteur lit les choix, et la porte pour se connecter.
			$body .= '<ul class="mb-3">';

			foreach ($options as $o)
			{
				$body .= '<li>'.nf_texte($o['label']).'</li>';
			}

			$body .= '</ul>'.$this->_invitation_a_se_connecter();
		}
		else
		{
			$body .= $this->_formulaire_de_vote($survey, $options);
		}

		return $this->panel()->title($survey['title'], 'fas fa-poll')->body($body);
	}

	private function _invitation_a_se_connecter(): string
	{
		return '<div class="alert alert-info d-flex align-items-center justify-content-between gap-2 mb-0">'.$this->lang('Connecte-toi pour voter.')
			.' <a class="btn btn-primary btn-sm" href="'.url('user/login').'">'.icon('fas fa-sign-in-alt').' '.$this->lang('Se connecter').'</a></div>';
	}

	/**
	 * Les réponses à cocher, et le bouton. `required` ne vaut que pour un choix unique : sur des cases, le navigateur
	 * l'exige de CHACUNE, et obligeait à tout cocher. Un choix multiple laissé vide est refusé par _vote().
	 *
	 * @param array<string, mixed>       $survey
	 * @param list<array<string, mixed>> $options
	 */
	private function _formulaire_de_vote(array $survey, array $options): string
	{
		$multiple = (bool) $survey['multiple_choice'];
		$html     = '<form method="post" action="'.url('surveys/vote/'.$survey['id'].'/'.url_title($survey['title'])).'">';

		foreach ($options as $o)
		{
			$id    = (int) $o['id'];
			$html .= '<div class="form-check">'
				.'<input class="form-check-input" type="'.($multiple ? 'checkbox' : 'radio').'" name="option_ids'.($multiple ? '[]' : '').'" id="opt-'.$id.'" value="'.$id.'"'.($multiple ? '' : ' required').'>'
				.'<label class="form-check-label" for="opt-'.$id.'">'.nf_texte($o['label']).'</label>'
				.'</div>';
		}

		return $html.'<button type="submit" class="btn btn-primary mt-3"><i class="fas fa-check"></i> '.$this->lang('Voter').'</button></form>';
	}

	public function _vote($survey)
	{
		$user = $this->user();

		// Un vote à la fois par membre et par sondage : deux envois simultanés lisaient tous deux « pas encore voté » et
		// votaient deux fois (audit du 2026-11-02). Le verrou tombe avec la connexion, à la fin de la requête.
		$verrou = NeoFrag()->db->query('SELECT GET_LOCK("nf_sondage_'.(int) $survey['id'].'_'.(int) $user->id.'", 5) AS verrou')->row();

		// Pas obtenu en cinq secondes : l'autre envoi est encore en cours, et rien n'empêcherait de voter deux fois.
		if (!is_scalar($verrou) || (int) $verrou !== 1)
		{
			notify($this->lang('Ton vote n’a pas pu être enregistré. Réessaie dans un instant.'), 'danger');
			redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
		}

		// Anti double vote
		$has_voted = !NeoFrag()->db->from('nf_surveys_votes')->where('survey_id', $survey['id'])->where('user_id', $user->id)->empty();

		if ($has_voted)
		{
			notify($this->lang('Tu as déjà voté à ce sondage.'));
			redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
		}

		$option_ids = $_POST['option_ids'] ?? [];
		if (!is_array($option_ids))
		{
			$option_ids = [$option_ids];
		}
		$option_ids = array_filter(array_map('intval', $option_ids));

		if (empty($option_ids))
		{
			notify($this->lang('Aucune option sélectionnée.'));
			redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
		}

		// Si choix unique, garder seulement le premier
		if (!$survey['multiple_choice'])
		{
			$option_ids = [reset($option_ids)];
		}

		// Vérifier que les options appartiennent bien au sondage (cast int + IN list manuel)
		$option_ids = array_filter(array_map('intval', $option_ids));
		if (empty($option_ids))
		{
			notify($this->lang('Vote invalide.'));
			redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
		}
		$valid_ids = [];
		// Une requête à UNE colonne rend des scalaires, pas des lignes (`Db::get()`). La version
		// précédente lisait `$row['id']` sur un entier, donc 0 : aucune option n'était jamais reconnue,
		// aucun vote n'était enregistré — et le votant lisait quand même « Merci pour ton vote ! ».
		$rows = NeoFrag()->db->select('id')->from('nf_surveys_options')->where('survey_id', $survey['id'])->get();
		foreach ($rows as $option_id)
		{
			if (in_array((int)$option_id, $option_ids, TRUE))
			{
				$valid_ids[] = (int)$option_id;
			}
		}

		// Un vote dont aucune option n'appartient au sondage n'est pas un vote : le dire, au lieu de
		// remercier pour un vote qui n'a pas eu lieu.
		if (empty($valid_ids))
		{
			notify($this->lang('Vote invalide.'));
			redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
		}

		if ($this->_enregistrer_vote((int) $survey['id'], (int) $user->id, $valid_ids))
		{
			notify($this->lang('Merci pour ton vote !'));
		}
		else
		{
			notify($this->lang('Ton vote n’a pas pu être enregistré. Réessaie dans un instant.'), 'danger');
		}

		redirect('surveys/'.$survey['id'].'/'.url_title($survey['title']));
	}

	/**
	 * Toutes les réponses choisies, ou aucune : une seule enregistrée sur trois, et le membre ne pouvait plus voter, son
	 * vote étant jugé fait (audit du 2026-12-29). FAUX si la base refuse.
	 *
	 * @param list<int> $reponses
	 */
	private function _enregistrer_vote(int $survey_id, int $user_id, array $reponses): bool
	{
		$db = NeoFrag()->db;
		$db->transaction();

		try
		{
			foreach ($reponses as $option_id)
			{
				$db->insert('nf_surveys_votes', [
					'survey_id' => $survey_id,
					'option_id' => $option_id,
					'user_id'   => $user_id
				]);
			}

			$db->commit();

			return TRUE;
		}
		catch (Erreur_SQL)
		{
			$db->rollback();

			return FALSE;
		}
		catch (\Throwable $e)
		{
			$db->rollback();
			throw $e;
		}
	}
}
