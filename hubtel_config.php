<?php // Fill these in from your Hubtel dashboard (Programmable keys). Keep this file private and never share it.
const HUBTEL_API_ID='';
const HUBTEL_API_KEY='';
const HUBTEL_COLLECTION_ACCOUNT='';                              // your collection (POS sales) account number
const HUBTEL_CALLBACK_URL='https://YOUR-DOMAIN/hubtel_callback.php'; // must be public HTTPS
// Production hosts. For sandbox testing, use the hosts shown in Hubtel's Workbench instead.
const HUBTEL_RMP_BASE='https://rmp.hubtel.com';
const HUBTEL_STATUS_BASE='https://api-txnstatus.hubtel.com';
// Network codes sent as "Channel". Confirm these against Hubtel's channel table and edit here if they differ.
const HUBTEL_CHANNELS=['mtn-gh'=>'MTN','vodafone-gh'=>'Telecel (Vodafone)','tigo-gh'=>'AirtelTigo'];
