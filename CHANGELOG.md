# Changelog

## 1.1.0

- Store the license as a network option on multisite and as a normal option on a single site, so the key is entered once per network.
- Count one license seat per unique domain: a network-activated plugin and any theme on multisite send the network home URL; a plugin activated per site sends that subsite's home URL.
- Require `manage_network_options` to manage the license on multisite, including when the form is rendered from a product settings page.
- Register a new subdomain hostname before the first update check when a plugin is activated per site, because the license server records seats on validate.
- Keep a hostname-only license error on one subdomain from revoking the network license.
- Deactivate every hostname the network recorded when the license is removed.

## 1.0.0

- First standalone release of the Product Manager client updater.
