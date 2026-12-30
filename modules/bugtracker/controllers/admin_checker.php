<?php
declare(strict_types=1);
namespace NF\Modules\Bugtracker\Controllers;
use NF\NeoFrag\Loadables\Controllers\Module_Checker;

class Admin_Checker extends Module_Checker
{
	/** Par pages, ses commentaires comptés pour les seuls tickets montrés : la liste entière mettait cinq secondes à deux mille. */
	public function index($page = '')
	{
		$tickets = $this->db()	->select('t.id', 't.title', 't.type', 't.priority', 't.status', 'u.username AS reporter', '(SELECT COUNT(*) FROM nf_bug_comments c WHERE c.ticket_id = t.id) AS nb_comments')
								->from('nf_bug_tickets t')
								->join('nf_user u', 't.user_id = u.id', 'LEFT')
								// « Doublon » manquait à l'ordre : ces tickets clos passaient devant les ouverts.
								->order_by('FIELD(t.status, "open","in_progress","resolved","closed","wont_fix","duplicate") ASC, t.created_at DESC, t.id DESC');

		$clos   = 't.status IN ("resolved", "closed", "wont_fix", "duplicate")';
		$compte = NeoFrag()->db	->select('SUM(NOT '.$clos.') AS ouverts', 'SUM('.$clos.') AS clos', 'SUM(t.priority = "critical" AND t.status = "open") AS critiques')
								->from('nf_bug_tickets t')
								->row();

		return [$this->module->pagination->fix_items_per_page(24)->get_requete($tickets, $page), array_map('intval', (array) $compte)];
	}

	public function _edit($id, $title)
	{
		$t = NeoFrag()->db->select('*')->from('nf_bug_tickets')->where('id', $id)->row();
		return $t ? [$t] : NULL;
	}

	public function _delete($id, $title)
	{
		$t = NeoFrag()->db->select('id', 'title')->from('nf_bug_tickets')->where('id', $id)->row();
		return $t ? [$t] : NULL;
	}
}
