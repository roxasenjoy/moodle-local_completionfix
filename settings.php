<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('reports', new admin_externalpage(
        'local_completionfix',
        get_string('pluginname', 'local_completionfix'),
        new moodle_url('/local/completionfix/index.php'),
        'local/completionfix:manage'
    ));
}
