# Upstream proposal: Prefer Portainer HTTPS 9443 for the direct dashboard link

**Status:** Draft for manual submission. The connected GitHub integration could not create an issue in the upstream repository (HTTP 403). **Not filed upstream yet.**

**Upstream issue URL:** https://github.com/paul-norman/WD-NAS-App-Builder/issues/new

**Suggested title:** Suggestion: prefer Portainer HTTPS 9443 for direct dashboard link (retain Nginx priority)

## Suggested issue body

Hi, thanks for maintaining the WD NAS App Builder.

I noticed that the Docker app's **Open Portainer** button currently uses the configured Nginx URL when available, and otherwise falls back to **HTTP on port 9000**:

```js
// apps/docker/manage/index.php
part('portainer-link').href = site || 'http://' + window.location.hostname + ':9000/';
```

The current Docker app starts Portainer with both published ports `9000:9000` (HTTP) and `9443:9443` (HTTPS). Portainer has supported native HTTPS on 9443 for some time.

Would it make sense to **prefer `https://<NAS-hostname>:9443/` for the direct link** when no Nginx site is configured, while **preserving the existing Nginx-first behavior**?

I would **not** recommend an automatic downgrade from HTTPS 9443 to HTTP 9000 if HTTPS fails; HTTP could remain available as an explicit optional/legacy choice.

I am **not requesting a change to the existing Nginx integration**. Before proposing a patch, I wanted to ask whether there is an intentional compatibility or UX reason for selecting HTTP 9000 by default (for example self-signed certificate warnings, firmware browser behavior or older Portainer releases).

Thanks for considering this.

---

**Our fork:** Keep original general dashboard and Nginx behavior unchanged until upstream discussion. EX4100-specific work is independent.
