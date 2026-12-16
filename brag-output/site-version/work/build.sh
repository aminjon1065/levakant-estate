#!/bin/bash
# Кадры и звук → brag.mp4 (1080×1920, 30 к/с), обложка → brag.jpg (кадр 0)
set -e
cd "$(dirname "$0")"
ffmpeg -v error -y -framerate 30 -i frames/%04d.jpg -i audio/track.wav \
  -vf "crop=1080:1920:0:0,scale=1080:1920:in_color_matrix=bt601:out_color_matrix=bt709:in_range=pc:out_range=tv,format=yuv420p" \
  -c:v libx264 -crf 17 -preset medium -r 30 -colorspace bt709 -color_primaries bt709 -color_trc bt709 -color_range tv \
  -c:a aac -b:a 192k -ar 48000 -movflags +faststart brag.tmp.mp4
mv brag.tmp.mp4 ../brag.mp4
ffmpeg -v error -y -i frames/0000.jpg -vf "crop=1080:1920:0:0" -q:v 2 ../brag.jpg
ffprobe -v error -select_streams v:0 -show_entries stream=nb_frames,width,height -show_entries format=duration -of csv=p=0 ../brag.mp4
