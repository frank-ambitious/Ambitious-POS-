<?php // Payment gateway structure. Add one class per provider (e.g. Paystack, Hubtel) implementing Gateway.
interface Gateway{ public function charge(float $amount,string $currency,array $meta):array; public function verify(string $reference):bool; }
class ManualGateway implements Gateway{ // default: staff type the momo/card/bank reference at the till
  public function charge(float $amount,string $currency,array $meta):array{return ['status'=>'recorded','reference'=>$meta['reference']??''];}
  public function verify(string $reference):bool{return $reference!=='';}
}
