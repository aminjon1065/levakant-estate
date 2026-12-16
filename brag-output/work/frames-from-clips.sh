#!/bin/bash
# Кадры из снятых клипов (24 к/с, по 121 кадру) → fg/<сцена>/0001.jpg …, 1080×1920
set -e
cd "$(dirname "$0")"
CLIPS="${1:-../../../levakant-video/estate-9x16/clips}"
for c in s1-descent s2-day-dusk s3-shops s4-living s5-kitchen s6-bedroom s7-night; do
  n=${c%%-*}; mkdir -p fg/$n
  src="$CLIPS/$c.mp4"; [ -f "$src" ] || src="$CLIPS/$c-t1.mp4"
  ffmpeg -v error -y -i "$src" -vf "scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920" -q:v 2 fg/$n/%04d.jpg
  echo "$n: $(ls fg/$n | wc -l) кадров"
done
