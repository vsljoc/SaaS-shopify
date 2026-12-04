#!/bin/sh
cd /c/xampp/htdocs/SaaS-shopify
for p in "$@"; do
  node C:/Users/Dell/.claude/skills/design-taste-frontend/scripts/inspect.mjs http://127.0.0.1:8091/design/pages/$p.html --out .taste-skill/sf-commerce/$p > .taste-skill/sf-commerce/$p.log 2>&1
  echo "== $p"; grep -E "^\s+\[(hairline|covered-text|overflow|contrast|headline|ragged|empty|h-scroll|small-target|scroll)[^]]*\]|RESULT|^\s+\[[a-z-]+\]" .taste-skill/sf-commerce/$p.log | grep -vE "few-pictures|still-page|no-footage|font-not-dealt|name-only-title|dashed|size-count" 
done
