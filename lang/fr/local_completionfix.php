<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Correction des achèvements';
$string['completionfix:manage'] = 'Détecter et corriger les incohérences d\'achèvement de cours';

$string['scan'] = 'Scanner';
$string['simulate'] = 'Simuler les corrections';
$string['apply'] = 'Appliquer les corrections';
$string['exportcsv'] = 'Exporter CSV';
$string['back'] = 'Retour au scan';
$string['cancel'] = 'Annuler';

$string['filter_courseid'] = 'ID(s) de cours (séparés par virgule, optionnel)';
$string['filter_userid'] = 'ID(s) utilisateur (séparés par virgule, optionnel)';
$string['filter_coursemoduleid'] = 'ID du course module (optionnel)';
$string['filter_limit'] = 'Limite de résultats';

$string['inconsistencies_found'] = '{$a} incohérence(s) détectée(s)';
$string['no_inconsistencies'] = 'Aucune incohérence détectée avec ces filtres.';
$string['no_rows_selected'] = 'Aucune ligne sélectionnée.';

$string['simulation_summary'] = 'Récapitulatif de simulation';
$string['simulation_required'] = 'Vous devez simuler les corrections avant de pouvoir les appliquer.';
$string['simulation_corrections'] = '{$a} corrections seraient appliquées';
$string['simulation_users'] = '{$a} utilisateur(s) concerné(s)';
$string['simulation_courses'] = '{$a} cours concerné(s)';

$string['confirm_apply'] = 'Vous êtes sur le point d\'appliquer {$a} corrections. Continuer ?';
$string['fixes_applied'] = '{$a->count} correction(s) appliquée(s) (batch : {$a->batchid})';
$string['fixes_failed'] = '{$a} échec(s)';

$string['col_user'] = 'Utilisateur';
$string['col_course'] = 'Cours';
$string['col_quiz'] = 'Quiz';
$string['col_state_now'] = 'État actuel';
$string['col_state_future'] = 'État futur';
$string['col_method'] = 'Méthode';
$string['col_result'] = 'Résultat';
$string['col_error'] = 'Erreur';
$string['col_crit_timecompleted'] = 'Critère terminé le';
$string['col_course_timecompleted'] = 'Cours terminé le';
$string['col_criteriaid'] = 'ID critère';

$string['settings_section'] = 'Correction des achèvements';
