<?php // CLI only: php install.php <username> <password>
if(PHP_SAPI!=='cli')exit('CLI only');
require 'config.php';
[$s,$u,$p]=$argv+[null,null,null]; if(!$u||strlen($p)<8)exit("Usage: php install.php user password(8+ chars)\n");
db()->prepare("INSERT INTO users(username,password_hash,full_name,role_id,branch_id) VALUES(?,?,?,1,NULL)")->execute([$u,password_hash($p,PASSWORD_DEFAULT),'Administrator']);
echo "Super Administrator created.\n";
