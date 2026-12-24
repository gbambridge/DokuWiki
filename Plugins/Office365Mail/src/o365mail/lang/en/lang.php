<?php

$lang['menu'] = 'Office 365 mail';
$lang['heading'] = 'Office 365 mail';

$lang['needsettings'] = 'First fill in the tenant ID, client ID and client secret in the Configuration Settings.';
$lang['needhttps'] = 'This wiki\'s address is not HTTPS, so Microsoft will refuse the sign-in. '
    . 'If the wiki does use HTTPS, set the baseurl option in the Configuration Settings.';
$lang['redirect'] = 'Redirect URI to enter in Microsoft Entra:';

$lang['status'] = 'Status:';
$lang['connected'] = 'Connected as %s';
$lang['sendingas'] = 'Sending as %s';
$lang['notconnected'] = 'Not connected';
$lang['broken'] = 'Sign-in has stopped working. Please reconnect.';
$lang['lasterror'] = 'Last problem: %s';

$lang['connect'] = 'Connect to Office 365';
$lang['reconnect'] = 'Reconnect';
$lang['disconnect'] = 'Disconnect';
$lang['connecthelp'] = 'You will be taken to Microsoft\'s own sign-in page. The wiki never sees the password.';

$lang['connectok'] = 'Connected as %s. Now send a test message.';
$lang['connectfail'] = 'Could not connect: %s';
$lang['stale'] = 'the sign-in took too long or was started in another browser session. Please try again.';
$lang['disconnected'] = 'Disconnected. The wiki has deleted its Office 365 sign-in.';

$lang['to'] = 'Send test to:';
$lang['send'] = 'Send test';
$lang['ok'] = 'Office 365 accepted the message. Check that it arrives.';
$lang['fail'] = 'The test message was not sent.';
$lang['badto'] = 'Enter a valid email address.';
$lang['error'] = 'Office 365 mail: %s';
$lang['banner'] = 'Wiki email has stopped: the Office 365 sign-in needs reconnecting. %s';
