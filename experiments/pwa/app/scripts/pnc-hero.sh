#!/bin/sh
# Puts the P&C site's hero photo on the server (P-WPCG-14, Gaurav 21 Dec 2026: "a nice representative photo from free
# photo sites like Pexels"). Source: https://www.pexels.com/photo/group-of-children-walking-on-the-street-8457621/
# by Norma Mortenson, Pexels licence (free use, no credit needed): https://www.pexels.com/license/
# usage: sh pnc-hero.sh <site public_html>. Idempotent; refuses a file that doesn't match the pinned checksum.
set -e
SUM=255e2332283dd3368a66b5df037e33f22ab9fbdf183a30e2b03daf638411b208
URL='https://images.pexels.com/photos/8457621/pexels-photo-8457621.jpeg?auto=compress&cs=tinysrgb&w=1920'
D=$1/wp-content/uploads/wpcg-app/brand/pnc
F=$D/hero-pexels-8457621.jpg
mkdir -p "$D"
if [ -f "$F" ] && echo "$SUM  $F" | sha256sum -c --quiet 2>/dev/null; then echo "hero already in place"; exit 0; fi
curl -sfL -o "$F.new" "$URL"
echo "$SUM  $F.new" | sha256sum -c --quiet || { rm -f "$F.new"; echo "checksum mismatch, hero not changed"; exit 1; }
mv "$F.new" "$F"
echo "hero in place"
