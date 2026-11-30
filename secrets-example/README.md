# Example secret files

Templates for the secret files the server needs. They contain no secrets. The real
files live only on the server and are never committed. This folder's `.gitignore`
rules only allow `*.example` files and this README here, so a filled-in copy
left here by mistake isn't committed.

| Example | On the server | Used by |
|---|---|---|
| `slurp_credentials.example` | `/usr/local/etc/dw-docker/secrets/slurp_credentials` | slurp |
| `google_dis.json.example` | `/usr/local/etc/dw-docker/secrets/google_dis.json` | dis-scripts |
| `op_config.py.example` | `/usr/local/etc/dw-docker/secrets/op_config.py` | op, op-armorial |
| `op_db_password.example` | `/usr/local/etc/dw-docker/secrets/op_db_password` | op-db, op, op-backup |
| `op_db_root_password.example` | `/usr/local/etc/dw-docker/secrets/op_db_root_password` | op-db |
| `op-admin.htpasswd.example` | `/usr/local/etc/nginx-proxy/htpasswd/op-admin` | proxy (basic auth for opadmin) |

## Creating them on the server

```bash
S=/usr/local/etc/dw-docker/secrets
sudo mkdir -p $S

# Passwords: generate, don't copy the examples. No newline at the end.
sudo sh -c "openssl rand -hex 24 | tr -d '\n' > $S/op_db_password"
sudo sh -c "openssl rand -hex 24 | tr -d '\n' > $S/op_db_root_password"

# Files with content to fill in: copy the example, then edit it.
sudo cp ~/dw-docker/secrets-example/op_config.py.example $S/op_config.py
sudo cp ~/dw-docker/secrets-example/google_dis.json.example $S/google_dis.json
sudoedit $S/op_config.py $S/google_dis.json

# htpasswd files (Debian package apache2-utils), bcrypt only. -c creates the file.
sudo htpasswd -cBC 12 $S/slurp_credentials <user>

# Readable by the containers' user (uid 10001) only:
sudo chown -R 10001:10001 $S
sudo chmod 700 $S
sudo chmod 400 $S/*
```

The proxy's basic-auth file is read by nginx (uid/gid 101), so it lives with the
proxy's other files and has a different owner:

```bash
sudo mkdir -p /usr/local/etc/nginx-proxy/htpasswd
sudo htpasswd -cBC 12 /usr/local/etc/nginx-proxy/htpasswd/op-admin <name>   # -c only the first time
sudo chown root:101 /usr/local/etc/nginx-proxy/htpasswd/op-admin
sudo chmod 640 /usr/local/etc/nginx-proxy/htpasswd/op-admin
```

`op_db_password` and `op_db_root_password` are only used when `op-db` initialises an
empty volume. Changing the files later doesn't change the passwords in the
database: change them with `ALTER USER` in MariaDB as well.
