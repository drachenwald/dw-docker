# Drachenwald Kingdom Web setup

This repo contains configuration used to deploy and serve websites for
Drachenwald.

Each individual website has its own repository, including a Github Actions
workflow that build the website and packages it as a Docker image containing
a web server.

This repo contains a `docker-compose.yml` which runs each of the websites from
their most recent image, and a reverse proxy which provides HTTPS termination
and routes the requests to the correct container.

It also contains an `nginx.conf` which configures the reverse proxy.

## When you update this repo

This repo does not use GitHub Actions. Changes must be manually deployed to
the server.

If you need to make a change to these files (for example, to add a new
website) first commit the changes to this repo. Then on the server:

```bash
sudo su dwdocker
cd ~/dw-docker
git pull
cd compose
docker compose down
docker compose up -d
```

This will update the local copies of the files and restart the containers.

## Automatic updates on rebuild

The `dwdocker` user has password disabled, but it is configured to allow SSH
connections using a specific private key.

This private key is configured in the environmental secrets of the
[drachenwald/drachenwald](https://github.com/drachenwald/drachenwald) repo,
that deploys the main Drachenwald website.

The final step of that repo's GitHub Actions workflow connects to the server
over SSH. The `dwdocker` account is configured to immediately kick off a
`docker compose up -d`, which refreshes the docker containers, and then
disconnect the SSH session. The public key and compose command are configured
on the server in `/home/dwdocker/.ssh/authorized_keys`.

## Adding a new website

### Step 1: Generating the docker image

To add a new website to the server, first the website needs to be packaged as
as Docker image, including a lightweight web server.

Generate the HTML as per a normal build, then choose a web server
that already has a suitable Docker container (such as `nginx`). In the
`Dockerfile`, `COPY` the built HTML into the container at the document root.

Use the GitHub Actions workflow to build and publish the Docker image to
GitHub Packages, using [GitHub's
instructions](https://docs.github.com/en/actions/tutorials/publish-packages/publish-docker-images).
Alternatively, [this commit shows an example of how to edit an existing
GitHub Actions workflow](https://github.com/drachenwald/ceremonies/commit/e38ba762ac572a16f1c6ad1aa79d98a12b8daca1#diff-7829468e86c1cc5d5133195b5cb48e1ff6c75e3e9203777f6b2e379d9e4882b3) to build the image from a suitable
Dockerfile.

The first time you successfully publish an image to Github Packages, you'll
need to make it public. In your repo, go to `Packages` (in the right sidebar),
select the package, select `Package Settings` (right sidebar), scroll down and
choose `Change package visibility`. Set visibility to **public.** This should
only need to be done once per repo.

Check that you can download and run the package from another machine using
`docker run`.

### Step 2: Running the new container

When you make changes to the `nginx.conf` or `docker-compose.yml` files, don't
change them in-place on the server. Instead, `git clone` this repo elsewhere,
make the changes, and push them to GitHub, before following the instructions
above in [When you update this repo](#when-you-update-this-repo).

To add a website to the reverse proxy, add a new section to
[compose/docker-compose.yml](compose/docker-compose.yml) under the `services:` section. Substitute the values
in ALL CAPS with the values for the new website.

```yaml
  SHORTNAME:
    image: ghcr.io/drachenwald/REPO_NAME:main
    pull_policy: always
    restart: always
```

This will cause `docker compose` to run the new container. We also need to
configure the reverse proxy to serve the new site.

### Step 3: Adding it to the reverse proxy

Edit [proxy-conf/nginx.conf](proxy-conf/nginx.conf). Near the bottom,
within the `http {}` section, add a new `server {}` section, again
substituting the values in ALL CAPS.


```nginx
    server {
        listen       80;
        listen  [::]:80;
        server_name  SHORTNAME.drachenwald.org;

        location / {
            proxy_pass http://SHORTNAME:80;
        }
    }
```

Follow the instructions to update the server configuration
under [When you update this repo](#when-you-update-this-repo).

### Step 4: Add to DNS

In the Cloudflare DNS panel, add a new entry for **SHORTNAME** as a CNAME to
the VPS server name. Make sure that proxying is toggled on; the site will not
work if proxying is off (for reasons explained in the section on TLS.)

## Cloudflare and SSL/TLS

All requests to the web server must be proxied through Cloudflare.

We don't have public TLS certificates on the server. Instead, there is a
long-lived [Cloudflare Origin CA](https://developers.cloudflare.com/ssl/origin-configuration/origin-ca/)
certificate that secures the connection between Cloudflare and our server.
It's only useful for that one purpose; it's not accepted by regular browsers.
The cert has a lifetime of 15 years.

Furthermore, the WAF is also configured to only accept connections from
Cloudflare. This is enforced by means of
[Authenticated Origin Pulls](https://developers.cloudflare.com/ssl/origin-configuration/authenticated-origin-pull/).
If a browser tries to connect to the proxy directly, without presenting
Cloudflare's certificate, the request will be refused.

The relevant certs are located on the server in
`/usr/local/etc/nginx-proxy/certs` and mounted into the proxy's container.

## Sites

The **waf** container accepts the connection from Cloudflare. If the request
passes the Web Application Firewall checks, it's passed on to **proxy.**

The **proxy** container passes the request on to one of the website containers
based on the hostname in the URL:


|Shortname  |URL                                |Repo               |
|-----------|-----------------------------------|-------------------|
|waf        |All                                |[coreruleset/modsecurity-crs-docker](https://github.com/coreruleset/modsecurity-crs-docker)|
|proxy      |All                                |[drachenwald/dw-docker](https://github.com/drachenwald/dw-docker/)|
|drachenwald|https://drachenwald.org/           |[drachenwald/drachenwald](https://github.com/drachenwald/drachenwald/)|
|staging    |https://staging.drachenwald.org/   |[drachenwald/drachenwald](https://github.com/drachenwald/drachenwald/) (**staging** branch)|
|ceremonies |https://ceremonies.drachenwald.org/|[drachenwald/ceremonies](https://github.com/drachenwald/ceremonies)|
|forms      |https://forms.drachenwald.org/     |[drachenwald/forms](https://github.com/drachenwald/forms)|
|scripts    |https://scripts.drachenwald.org/   |[drachenwald/dw-scripts](https://github.com/drachenwald/dw-scripts)|
|(proxy)    |https://dis.drachenwald.org/data/  |served by the proxy from the `dis-data` volume|
|slurp      |https://dis.drachenwald.org/slurp  |[drachenwald/dw-dis-scripts](https://github.com/drachenwald/dw-dis-scripts) (`slurp/` folder)|
|dis-scripts|(cron job)                         |[drachenwald/dw-dis-scripts](https://github.com/drachenwald/dw-dis-scripts)|

## DIS data services

DIS serves JSON data at `https://dis.drachenwald.org/data/<name>.json` from the
`dis-data` volume:

- **slurp** writes `data/<name>.json` when a client sends
  `POST /slurp?to=<name>` with basic auth and a base64 JSON body.
- **dis-scripts** (cron jobs) fetches the Google Sheets listed in its
  `google_sheets.json` into `data/` hourly at :20. Hourly at :01, `fetch_rss.py`
  writes the This is Drachenwald posts, RSS and feed list into `data/`. These
  are the same times as on the old server.
- **proxy** serves `data/` from the volume, mounted read-only, and passes
  `/slurp` to slurp. All nginx configuration is in
  [proxy-conf/nginx.conf](proxy-conf/nginx.conf).

The slurp and dis-scripts images are both built from the
[drachenwald/dw-dis-scripts](https://github.com/drachenwald/dw-dis-scripts) repo, by
two workflows: `slurp.yml` builds `ghcr.io/drachenwald/dw-slurp` from the `slurp/`
folder only, and `scripts.yml` builds `ghcr.io/drachenwald/dw-dis-scripts` from the
rest. Each image contains only its own part and is rebuilt only when that part
changes. Make each package public after its first
publish (see [Step 1](#step-1-generating-the-docker-image)); otherwise the server
can't pull it. The images contain no secrets.

### Secrets

Secrets are kept only on the server, in `/usr/local/etc/dw-docker/secrets/`,
and mounted read-only into the containers:

|File               |Contents|
|-------------------|--------|
|`slurp_credentials`|htpasswd file with bcrypt hashes, one line per slurp client|
|`google_dis.json`  |Google service account key for dis-scripts|

Create the files, then make them readable by the containers (uid 10001) only:

```bash
sudo mkdir -p /usr/local/etc/dw-docker/secrets
# ... put the files there ...
sudo chown -R 10001:10001 /usr/local/etc/dw-docker/secrets
sudo chmod 700 /usr/local/etc/dw-docker/secrets
sudo chmod 400 /usr/local/etc/dw-docker/secrets/*
```

Create or update `slurp_credentials` with `htpasswd` (Debian package
`apache2-utils`). slurp accepts only bcrypt hashes (`-B`), not Apache's default
`$apr1$`:

```bash
sudo htpasswd -cBC 12 /usr/local/etc/dw-docker/secrets/slurp_credentials <user>  # -c creates the file
```

Rerun the `chown`/`chmod` above afterwards. `docker compose up` fails if any of
the files is missing. slurp re-reads `slurp_credentials` on every request, so it
needs no restart. Clients sending data to slurp must use basic auth.

### Cron jobs

The jobs are in the compose `jobs` profile, so `docker compose up` does not start
them. [cron/crontab](cron/crontab) runs each one with `docker compose run --rm`,
which pulls the latest image, runs it once and removes the container. Install or
update the crontab as `dwdocker`:

```bash
crontab ~/dw-docker/cron/crontab
```

To run a job now: `cd ~/dw-docker/compose && docker compose run --rm dis-scripts`.
To view job output: `sudo journalctl -t dis-scripts -t fetch-rss`.

## Viewing logs

To follow the logs from all containers:

```bash
cd ~dwdocker/dw-docker/compose/
docker compose logs -f
```

You can view the logs of an individual container by specifiying its shortname:

```bash
cd ~dwdocker/dw-docker/compose/
docker compose logs drachenwald
```

To see the logs of a container that has terminated, run `docker ps -a` to find
the container ID of the stopped container, then run
`docker logs <container id>`. (Note that it's `docker`, not `docker compose`.)