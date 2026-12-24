<?php

$meta['tenant'] = ['string', '_pattern' => '/^$|^[A-Za-z0-9.\-]+$/'];
$meta['clientid'] = ['string', '_pattern' => '/^$|^[A-Fa-f0-9\-]{36}$/'];
$meta['secret'] = ['password', '_caution' => 'security'];
$meta['sender'] = ['email'];
$meta['smtphost'] = ['string', '_pattern' => '/^[A-Za-z0-9.\-]+$/'];
$meta['smtpport'] = ['numeric'];
$meta['loginbase'] = ['hidden'];
