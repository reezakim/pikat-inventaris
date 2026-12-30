#!/usr/bin/env bash
# Membuat zip plugin dari commit terakhir: bin/buat-zip.sh
#
# Dari commit, bukan dari folder kerja, supaya isinya selalu bisa dilacak dan berkas
# yang belum sengaja dimasukkan tidak ikut terbawa.
set -euo pipefail

cd "$(dirname "$0")/.."
plugin=pikat-inventaris

gagal() {
	echo "Batal: $1" >&2
	exit 1
}

[ -z "$(git status --porcelain)" ] || gagal "ada perubahan yang belum di-commit."

isi() { git show "HEAD:$plugin/$1"; }
header=$(isi "$plugin.php" | sed -n 's/^ \* Version: *//p')
konstanta=$(isi "$plugin.php" | sed -n "s/^define( 'PIKAT_VERSI', '\(.*\)' );/\1/p")
stabil=$(isi readme.txt | sed -n 's/^Stable tag: *//p')
[ -n "$header" ] && [ "$header" = "$konstanta" ] && [ "$header" = "$stabil" ] ||
	gagal "versinya tidak sama. Header $header, PIKAT_VERSI $konstanta, Stable tag $stabil."

mkdir -p rilis
hasil="rilis/$plugin-$header.zip"
git archive --format=zip -9 --output="$hasil" HEAD "$plugin"

# wordpress.org menolak zip di atas 10 MB dan yang berisi berkas tersembunyi.
daftar=$(git archive --format=tar HEAD "$plugin" | tar -t)
if terlarang=$(grep -E '/(tests/|\.)' <<<"$daftar"); then
	rm -f "$hasil"
	gagal "ada yang tidak boleh ikut: $terlarang"
fi
ukuran=$(wc -c <"$hasil")
if [ "$ukuran" -ge 10485760 ]; then
	rm -f "$hasil"
	gagal "ukurannya $ukuran byte, lewat 10 MB."
fi

echo "$hasil, $((ukuran / 1024)) KB, dari commit $(git rev-parse --short HEAD)"
