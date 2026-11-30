<?php
// phpMyAdmin settings for the OP (op-admin service). No secrets here.
// Officers log in with personal MariaDB accounts; never as root.
$cfg['Servers'][1]['AllowRoot'] = false;
$cfg['Servers'][1]['hide_db'] = '^(information_schema|performance_schema|mysql|sys)$';
$cfg['LoginCookieValidity'] = 3600;   // seconds of inactivity before logout
