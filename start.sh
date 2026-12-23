#!/bin/sh
set -eu
DATA_DIR_VALUE="${DATA_DIR:-/var/data}"
mkdir -p "$DATA_DIR_VALUE/uploads"
chown -R www-data:www-data "$DATA_DIR_VALUE"
exec apache2-foreground
