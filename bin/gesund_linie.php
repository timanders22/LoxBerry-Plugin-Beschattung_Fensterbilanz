<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Beschattung Fensterbilanz',
    'bibliothek' => 'html/fb_lib.php',
    'lage' => 'fb_gesund_lage',
    'takt' => array('cron.01min', 'cron.05min'),
    'konfig' => array('fensterbilanz.json' => '.backup.json'),
);
