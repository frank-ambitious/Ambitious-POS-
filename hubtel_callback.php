<?php // Hubtel posts the final result here. We only use it as a hint: the real status is re-checked with Hubtel.
require 'config.php';require_once 'hubtel_config.php';require_once 'gateways/Gateway.php';require_once 'gateways/HubtelGateway.php';
header('Content-Type: application/json');
$j=json_decode(file_get_contents('php://input'),true)?:[];
$ref=$j['Data']['ClientReference']??$j['data']['clientReference']??'';
if(is_string($ref)&&preg_match('/^[A-Za-z0-9]{1,36}$/',$ref)&&hubtel_ready()){try{hubtel_apply($ref,(string)($j['ResponseCode']??$j['responseCode']??''),(string)($j['Message']??$j['message']??''));}catch(Throwable $e){}}
echo json_encode(['ok'=>1]);
