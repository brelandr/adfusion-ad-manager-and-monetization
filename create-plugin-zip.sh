#!/usr/bin/env bash
# LTWD zip hygiene: no ._*, .DS_Store, .git, node_modules, .cursor*, backups or secrets in any zip built here.
[ -r "$HOME/wordpress-plugins/_shared/zip-hygiene.sh" ] && . "$HOME/wordpress-plugins/_shared/zip-hygiene.sh"
#
# Build adfusion-ad-manager-and-monetization.zip for WordPress.org / distribution.
# Run from the free plugin folder (same directory as adfusion.php and this script).
#
# Prerequisites: bash, rsync, zip.
#
# Output: ../adfusion-ad-manager-and-monetization.zip (parent directory of this plugin folder)
#

set -e

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
WORKSPACE_DIR="$( cd "${SCRIPT_DIR}/.." && pwd )"
PLUGIN_DIR="${SCRIPT_DIR}"
MAIN_FILE="${PLUGIN_DIR}/adfusion.php"

PLUGIN_SLUG="adfusion-ad-manager-and-monetization"

if [[ ! -f "${MAIN_FILE}" ]]; then
	echo "Missing ${MAIN_FILE}: run this script from the root of the ${PLUGIN_SLUG} plugin directory." >&2
	exit 1
fi

# Mirror premium zip hygiene: omit dev tooling, git, Composer vendor (runtime does not ship vendor).
RSYNC_EXCLUDES=(
	--exclude='.*'
	--exclude='.build-zip/'
	--exclude='.cursorrules'
	--exclude='.cursor/'
	--exclude='.git/'
	--exclude='.github/'
	--exclude='.gitignore'
	--exclude='.gitattributes'
	--exclude='.DS_Store'
	--exclude='node_modules/'
	--exclude='vendor/'
	--exclude='assets/src/'
	--exclude='tests/'
	--exclude='phpunit.xml'
	--exclude='phpunit.xml.dist'
	--exclude='phpcs.xml'
	--exclude='phpcs.xml.dist'
	--exclude='phpcs-security.xml'
	--exclude='.deploy-trigger'
	--exclude='.deploy-test'
	--exclude='*.zip'
	--exclude='*.sh'
	--exclude='*.md'
	--exclude='create-plugin-zip.sh'
)

build_plugin_zip() {
	local source_dir="$1"
	local plugin_slug="$2"
	local output_dir="$3"
	local zip_name="${plugin_slug}.zip"
	local build_dir="${output_dir}/.build-zip"
	local plugin_dir="${build_dir}/${plugin_slug}"

	rm -rf "${build_dir}"
	mkdir -p "${plugin_dir}"

	rsync -a "${RSYNC_EXCLUDES[@]}" "${source_dir}/" "${plugin_dir}/"

	cd "${build_dir}"
	zip -r "${output_dir}/${zip_name}" "${plugin_slug}" -x "*.DS_Store" -x ".*" -x ".*/*"
	cd - > /dev/null

	rm -rf "${build_dir}"

	echo "✅ Created ${zip_name} in ${output_dir}"
}

build_plugin_zip "${PLUGIN_DIR}" "${PLUGIN_SLUG}" "${WORKSPACE_DIR}"
