<?php
const DB_DSN='mysql:host=localhost;dbname=pos;charset=utf8mb4';
const DB_USER='root'; const DB_PASS='';   // change for production
const SESSION_TIMEOUT=1800;               // seconds of inactivity
function db(){static $p;return $p??=new PDO(DB_DSN,DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}
