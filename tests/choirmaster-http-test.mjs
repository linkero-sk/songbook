// ============================================
// STEP-07 / Balik D - izolovany HTTP test endpointu
// ============================================
// Spustenie: node tests/choirmaster-http-test.mjs
// Vytvori docasny docroot, spusti PHP vstaveny server a overi:
// D03 platny token, D04 neplatny token, D05 bez tokenu, D06 zakazane typy,
// D07 cudzi feed, zrusenie tokenu, CORS preflight a metody.
// Nemeni produkcne data ani repozitar.

import { spawn, spawnSync } from "node:child_process"
import crypto from "node:crypto"
import fs from "node:fs"
import os from "node:os"
import path from "node:path"
import { fileURLToPath } from "node:url"

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const SERVER_ROOT = path.resolve(__dirname, "..")

let checks = 0
let failures = 0
function check(label, ok, detail) {
	checks++
	if (ok) console.log(`  PASS  ${label}`)
	else {
		failures++
		console.log(`  FAIL  ${label}${detail !== undefined ? " -> " + JSON.stringify(detail) : ""}`)
	}
}
const delay = ms => new Promise(r => setTimeout(r, ms))

function canonical(value) {
	if (value === null) return "null"
	const type = typeof value
	if (type === "string" || type === "boolean") return JSON.stringify(value)
	if (type === "number") return Number.isFinite(value) ? JSON.stringify(value) : "null"
	if (Array.isArray(value)) return "[" + value.map(canonical).join(",") + "]"
	const keys = Object.keys(value).filter(k => value[k] !== undefined).sort()
	return "{" + keys.map(k => JSON.stringify(k) + ":" + canonical(value[k])).join(",") + "}"
}
function sha256(text) {
	return crypto.createHash("sha256").update(text, "utf8").digest("hex")
}
function categoryItem(key, name, songs) {
	const inline = { name, songs }
	const rev = sha256(canonical(inline))
	return { key, sha256: rev, rev, inline }
}
function manifestFor(feedId, items) {
	const songs = []
	const seen = new Set()
	for (const item of items) {
		for (const groupKey of item.inline.songs) {
			if (seen.has(groupKey)) continue
			seen.add(groupKey)
			songs.push({ groupKey, number: String(songs.length + 1), title: "Piesen " + (songs.length + 1), pageCount: 1 })
		}
	}
	return {
		app: "spevnik-sync",
		type: "manifest",
		schemaVersion: 1,
		feedId,
		name: "Lokalny nazov",
		revision: 123,
		generatedAt: "2026-12-03T20:00:00.000Z",
		songs,
		kinds: {
			pages: { schemaVersion: 1, items: [] },
			categories: { schemaVersion: 1, items },
			annotations: { schemaVersion: 1, items: [] },
			audio: { schemaVersion: 2, items: [] },
		},
		author: { name: "Daniela", avatarId: "note", colorId: "green" },
	}
}

const tmpRoot = fs.mkdtempSync(path.join(os.tmpdir(), "choirmaster-http-"))
const docroot = path.join(tmpRoot, "app")
fs.mkdirSync(path.join(docroot, "downloads", "sync", "v1"), { recursive: true })
fs.mkdirSync(path.join(docroot, "api"), { recursive: true })
fs.cpSync(path.join(SERVER_ROOT, "api"), path.join(docroot, "api"), { recursive: true })
const authDir = path.join(tmpRoot, "auth")
fs.mkdirSync(authDir, { recursive: true })

const routerPath = path.join(docroot, "router.php")
fs.writeFileSync(
	routerPath,
	`<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if (is_file($file)) {
    if (substr($file, -4) === '.php') { require $file; exit; }
    return false;
}
http_response_code(404);
`,
	"utf8"
)

// Admin feed: katalog aj feed bez markera (vlastni ho SFTP).
fs.mkdirSync(path.join(docroot, "downloads", "sync", "v1", "admin-feed"), { recursive: true })
fs.writeFileSync(
	path.join(docroot, "downloads", "sync", "v1", "admin-feed", "manifest.json"),
	JSON.stringify({ app: "spevnik-sync", type: "manifest", schemaVersion: 1, feedId: "admin-feed", name: "Admin", revision: 7, generatedAt: "2026-12-01T00:00:00.000Z", songs: [], kinds: { pages: { schemaVersion: 1, items: [] }, categories: { schemaVersion: 1, items: [] }, annotations: { schemaVersion: 1, items: [] }, audio: { schemaVersion: 2, items: [] } } }),
	"utf8"
)
fs.writeFileSync(
	path.join(docroot, "downloads", "sync", "v1", "feeds.json"),
	JSON.stringify({
		app: "spevnik-sync",
		type: "feeds",
		schemaVersion: 1,
		feeds: [{ feedId: "admin-feed", name: "Admin", revision: 7 }],
	}),
	"utf8"
)

const phpCreate = spawnSync(
	"php",
	[
		path.join(SERVER_ROOT, "api", "tools", "choirmaster-token.php"),
		"create",
		"--feed",
		"testfeed",
		"--name",
		"Test Feed",
		"--auth-dir",
		authDir,
	],
	{ encoding: "utf8" }
)
if (phpCreate.status !== 0) {
	console.error("Token sa nepodarilo vytvorit:", phpCreate.stderr)
	process.exit(1)
}
const tokenMatch = /token:\s+(\S+)/.exec(phpCreate.stdout || "")
const token = tokenMatch ? tokenMatch[1] : ""
check("CLI vytvori token", token.startsWith("testfeed."), phpCreate.stdout)

let server = null
try {
	const port = 8967
	server = spawn("php", ["-S", "127.0.0.1:" + port, "-t", docroot, routerPath], {
		stdio: "ignore",
		env: Object.assign({}, process.env, { CHOIRMASTER_AUTH_DIR: authDir }),
	})
	const base = "http://127.0.0.1:" + port
	let ready = false
	for (let i = 0; i < 40; i++) {
		await delay(250)
		try {
			const response = await fetch(base + "/api/publish-categories.php", { method: "OPTIONS" })
			if (response.status === 204) {
				ready = true
				break
			}
		} catch (error) {
			/* server este bezi */
		}
	}
	if (!ready) throw new Error("PHP server sa nespustil")

	const endpoint = base + "/api/publish-categories.php"
	const items = [
		categoryItem("vianoce", "Vianoce", ["g-1", "g-2"]),
		categoryItem("omsa", "Omsa", ["g-3"]),
	]
	const manifest = manifestFor("testfeed", items)

	async function post(body, auth, contentType) {
		const headers = { "Content-Type": contentType || "application/json" }
		if (auth) headers.Authorization = auth
		return fetch(endpoint, { method: "POST", headers, body })
	}

	console.log("\nD03 - platny token")
	let response = await post(JSON.stringify(manifest), "Bearer " + token)
	let payload = await response.json()
	check("HTTP 200", response.status === 200, response.status)
	check("odpoved ma ok a feedId", payload.ok === true && payload.feedId === "testfeed", payload)
	check("odpoved ma revision", Number(payload.revision) > 0, payload.revision)
	const manifestResponse = await fetch(base + "/downloads/sync/v1/testfeed/manifest.json")
	const stored = await manifestResponse.json()
	check("manifest je dostupny", manifestResponse.status === 200, manifestResponse.status)
	check("kategorie su ulozene", stored.kinds.categories.items.length === 2, stored.kinds.categories.items.length)
	check("cudzie typy su prazdne",
		stored.kinds.pages.items.length === 0 && stored.kinds.annotations.items.length === 0 && stored.kinds.audio.items.length === 0,
		null)
	const feedsDoc = await (await fetch(base + "/downloads/sync/v1/feeds.json")).json()
	const own = feedsDoc.feeds.find(f => f.feedId === "testfeed")
	const admin = feedsDoc.feeds.find(f => f.feedId === "admin-feed")
	check("katalog obsahuje novy feed", !!own && own.revision === payload.revision, feedsDoc.feeds)
	check("katalog zachoval admin feed", !!admin && admin.revision === 7, feedsDoc.feeds)

	console.log("\nD04 - neplatny token")
	response = await post(JSON.stringify(manifest), "Bearer testfeed." + "b".repeat(64))
	payload = await response.json()
	check("HTTP 401", response.status === 401, response.status)
	check("kod invalid-token", payload.error === "invalid-token", payload)

	console.log("\nD05 - bez tokenu")
	response = await post(JSON.stringify(manifest), null)
	payload = await response.json()
	check("HTTP 401", response.status === 401, response.status)
	check("kod invalid-token", payload.error === "invalid-token", payload)

	console.log("\nD06 - publikovanie piesni")
	const withPages = JSON.parse(JSON.stringify(manifest))
	withPages.kinds.pages.items.push({ key: "x", sha256: "a".repeat(64), rev: "a".repeat(64), path: "files/" + "a".repeat(64) + ".enc", bytes: 1 })
	response = await post(JSON.stringify(withPages), "Bearer " + token)
	payload = await response.json()
	check("HTTP 403", response.status === 403, response.status)
	check("kod kind-forbidden", payload.error === "kind-forbidden", payload)
	const storedAfterForbidden = await (await fetch(base + "/downloads/sync/v1/testfeed/manifest.json")).json()
	check("feed sa nezmenil", storedAfterForbidden.revision === stored.revision, [stored.revision, storedAfterForbidden.revision])

	console.log("\nD07 - cudzi feed")
	const foreign = manifestFor("admin-feed", items)
	response = await post(JSON.stringify(foreign), "Bearer " + token)
	payload = await response.json()
	check("HTTP 403", response.status === 403, response.status)
	check("kod feed-mismatch", payload.error === "feed-mismatch", payload)
	const adminManifest = await (await fetch(base + "/downloads/sync/v1/admin-feed/manifest.json")).json()
	check("admin feed zostal nezmeneny", adminManifest.revision === 7, adminManifest.revision)
	const feedsAfterForeign = await (await fetch(base + "/downloads/sync/v1/feeds.json")).json()
	check("admin zaznam v katalogu je nezmeneny",
		feedsAfterForeign.feeds.find(f => f.feedId === "admin-feed").revision === 7,
		feedsAfterForeign.feeds)

	console.log("\nDoplnkove kontroly")
	const revoked = spawnSync("php", [
		path.join(SERVER_ROOT, "api", "tools", "choirmaster-token.php"),
		"revoke",
		"--feed",
		"testfeed",
		"--auth-dir",
		authDir,
	], { encoding: "utf8" })
	check("CLI zrusi token", revoked.status === 0, revoked.stderr)
	response = await post(JSON.stringify(manifest), "Bearer " + token)
	payload = await response.json()
	check("zruseny token je odmietnuty", response.status === 401 && payload.error === "invalid-token", payload)

	response = await fetch(endpoint)
	check("GET je odmietnuty", response.status === 405, response.status)
	response = await fetch(endpoint, { method: "OPTIONS" })
	check("OPTIONS vrati 204", response.status === 204, response.status)
	check("OPTIONS ma CORS hlavicky",
		response.headers.get("access-control-allow-origin") === "*" &&
		(response.headers.get("access-control-allow-headers") || "").toLowerCase().includes("authorization"),
		Object.fromEntries(response.headers.entries()))

	response = await fetch(base + "/api/list-downloads.php")
	const catalog = await response.json()
	check("existujuci katalogovy endpoint funguje",
		response.status === 200 && Array.isArray(catalog.folders), catalog)

	response = await post("not-json", "Bearer " + token)
	check("nevalidny JSON je odmietnuty", response.status >= 400, response.status)
} finally {
	if (server && server.pid) {
		try {
			spawnSync("taskkill", ["/pid", String(server.pid), "/T", "/F"])
		} catch (error) {
			/* ignore */
		}
	}
	try {
		fs.rmSync(tmpRoot, { recursive: true, force: true })
	} catch (error) {
		/* ignore */
	}
}

console.log(`\nSpolu: ${checks} kontrol, ${failures} FAIL`)
process.exit(failures > 0 ? 1 : 0)
