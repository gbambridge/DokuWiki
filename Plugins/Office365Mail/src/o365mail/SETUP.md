# Office 365 mail for DokuWiki: setup

One person with admin rights does this once. Ordinary wiki users never see it.

**You need:** a wiki on HTTPS, PHP 8.2 or later, admin access to Office 365 and the wiki, and a web host that allows outgoing connections on port 587.

## 1. Choose the mailbox

| Choice | What to do |
|---|---|
| A normal mailbox, e.g. `wiki@yourdomain` | Connect as that account. It needs its own licence. |
| A shared mailbox, e.g. `wiki@yourdomain` | Connect as a person with a licensed account, give that person **Send as** permission on the shared mailbox (below), then enter the shared address in **sender** (step 4). |

Avoid connecting a personal mailbox directly, because all wiki mail would come from it.

**For the account you will connect with:** in the Microsoft 365 admin centre, go to **Users > Active users**, open the account, then **Mail > Manage email apps**, and make sure **Authenticated SMTP** is ticked. A shared mailbox doesn't need this itself.

**For a shared mailbox:** go to **Teams & groups > Shared mailboxes**, open it, choose its permissions, and add the person under **Send as**. "Read and manage" is not enough. Allow an hour or more for it to take effect.

## 2. Install the plugin

In DokuWiki: **Admin > Extension Manager > Manual Install**, and upload the zip as it is.

If you have the `smtp` plugin, disable it.

Then open **Admin > Office 365 mail** and copy the **Redirect URI** shown there.

## 3. Register the wiki with Microsoft

At <https://entra.microsoft.com>, go to **App registrations > New registration**.

1. Name: `Wiki mail`. Account type: this organisation only (single tenant).
2. Select **Register**, then copy the **Application (client) ID** and **Directory (tenant) ID**.
3. **Authentication > Add Redirect URI > Web**: paste the address from step 2 and select **Configure**. It must match exactly, including capitals.
4. **API permissions > Add a permission > Microsoft Graph > Delegated permissions**: tick `SMTP.Send`, add it, then select **Grant admin consent**.
5. **Certificates & secrets > New client secret**: copy the **Value** straight away. It is only shown once.

Put the secret's expiry date in your calendar. Mail stops when it expires.

## 4. Fill in the settings

**Admin > Configuration Settings > O365mail**: enter the tenant ID, client ID and client secret. Fill in **sender** only for a shared mailbox.

## 5. Connect and test

**Admin > Office 365 mail > Connect to Office 365**. Sign in on Microsoft's page. You return to the wiki, which shows the connected account. Then use **Send test**.

## If something goes wrong

| Message | What to do |
|---|---|
| Could not connect to smtp.office365.com on port 587 | Ask the web host to allow outgoing port 587. |
| AADSTS50011, on Microsoft's page | The redirect URI in Entra doesn't match the one on the plugin's page. |
| Client secret is wrong | Use the secret's **Value**, not its Secret ID. |
| Client secret has expired | Create a new one and paste it into the settings, then press **Reconnect**. |
| Authenticated SMTP is switched off | Turn it on for the **connected** account. See step 1. |
| Needs "Send as" permission | See step 1. If the permission is new, wait and try again. |
| Accepted, but never arrives | Look for a bounce message in the connected account. It may also mean **Send as** is missing. |
| Blocked by security defaults | The tenant's policy is refusing SMTP. |
| Wiki email has stopped | Press **Reconnect**. |

Failures are also written to DokuWiki's error log (**Admin > Log Viewer**).

## Good to know

- **No fallback.** Once the settings are filled in, a failed message is reported. It is never sent another way.
- **From address.** All mail comes from the connected or shared mailbox. If DokuWiki's own sender address is different, replies go there.
- **Staying connected.** Microsoft drops a sign-in that is unused for 90 days [1]. The plugin renews it weekly, as long as somebody visits the wiki. A password change doesn't end it, but a reset from the Microsoft 365 admin centre does [1].

## Security

- The client secret is stored in `conf/local.php`, and the sign-in in `data/meta/_o365mail.php`. Anyone who can read the web server's files or backups could send mail as the connected account, and as the shared mailbox. They could not read its mail.
- **Disconnect** deletes the wiki's copy. To cancel access completely, delete the client secret or the app registration in Entra.

## References

1. Microsoft, *Refresh tokens*: <https://learn.microsoft.com/en-us/entra/identity-platform/refresh-tokens>
2. Microsoft, *OAuth for IMAP, POP and SMTP*: <https://learn.microsoft.com/en-us/exchange/client-developer/legacy-protocols/how-to-authenticate-an-imap-pop-smtp-application-by-using-oauth>
3. Microsoft, *Redirect URI rules*: <https://learn.microsoft.com/en-us/entra/identity-platform/reply-url>

The Entra and admin centre menu names were written from general knowledge and may have moved.

Licence: GPL 2, the same as DokuWiki.
