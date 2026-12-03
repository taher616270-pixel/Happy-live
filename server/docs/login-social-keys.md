# Social sign-in keys (Facebook, TikTok, X, Snapchat)

Each platform gives you two values: a public ID and a secret. Save both in the panel (Third Party Settings, the platform's tab). The tab shows the steps for that platform, the Redirect URI to register at the platform, and a Test connection button. The secret is stored in the database and is never shown again; the app never carries it.

| Platform | Public ID | Secret | PKCE |
|---|---|---|---|
| Facebook | App ID | App Secret | not offered by the platform |
| TikTok | Client Key | Client Secret | not offered by the platform |
| X | OAuth 2.0 Client ID | Client Secret | yes |
| Snapchat | OAuth Client ID | Client Secret | yes |

## Security note: sign-in without PKCE

Facebook and TikTok do not accept a PKCE code challenge, so for these two platforms nothing ties the one-time code to the app that asked for it. The code comes back to the phone through the custom scheme `appgo://`. Any other app on the phone that registers the same scheme can read the code before this app does and try to use it; the server still verifies the `state` the app sent and the platform's answer, but it cannot tell the two apps apart.

What reduces the risk:

- The code is single use and short lived, and it is exchanged on the server with the secret, so a stolen code alone is not a session on another phone unless the thief is quick.
- Before production, move the return address from the custom scheme to App Links (Android) and Universal Links (iOS) on your own domain. A verified link can be opened only by the app that owns the domain, which closes the interception. This is a step to finish before you ship to users; the custom scheme is for testing.

X and Snapchat use PKCE, so a code taken by another app is useless without the verifier that stays in this app.
