<template>
	<div class="mcp-documentation">
		<p class="text-body-secondary">
			Le serveur MCP (Model Context Protocol) permet à une IA externe, comme DeepSeek Harness, de lire et de
			modifier TyCMS par des outils. L’IA n’appelle pas une action par fonctionnalité : elle écrit un programme
			du langage de scénario TyCMS, qu’elle exécute avec l’identité d’un compte de service.
		</p>

		<div class="alert alert-info" role="note">
			<strong>Comptes de service</strong> et <strong>jetons d’API</strong> se gèrent dans
			<strong>Utilisateurs et ACLs → Comptes de service</strong>, un écran réservé à ROOT.
			<template v-if="isRoot">
				<router-link :to="serviceAccountsPath">Ouvrir les comptes de service</router-link>.
			</template>
			<template v-else>
				Demandez à un administrateur ROOT le jeton du compte de service.
			</template>
		</div>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">1. Créer le compte de service</h2></div>
			<div class="card-body">
				<p>
					Le compte de service est l’identité avec laquelle l’IA agit. Il possède ses propres groupes, rôles et
					permissions et ne peut pas se connecter au site. Son Space de rattachement ne détermine pas le Space
					d’exécution : c’est le jeton qui le choisit.
				</p>
				<ol class="mb-3">
					<li>Dans <strong>Comptes de service</strong>, créez un compte avec un nom, une adresse e-mail et un Space.</li>
					<li>
						Dans <strong>Utilisateurs</strong> (filtre « Comptes de service »), attribuez-lui des groupes ou
						des rôles. Ne donnez que les droits utiles à l’IA.
					</li>
					<li>Vérifiez que le compte n’est pas bloqué.</li>
				</ol>
				<p class="small text-body-secondary mb-0">
					Les actions vérifient chacune les droits du compte sur le Space réel de la ressource : le serveur MCP
					ne contourne ni les ACL ni le Space.
				</p>
			</div>
		</section>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">2. Créer le jeton d’API</h2></div>
			<div class="card-body">
				<ol class="mb-3">
					<li>Dans <strong>Comptes de service</strong>, sélectionnez le compte puis <strong>Nouveau jeton</strong>.</li>
					<li>Donnez un nom au jeton, choisissez son <strong>Space d’exécution</strong> et, si besoin, une expiration.</li>
					<li>Copiez le secret affiché : il ne sera plus jamais montré. TyCMS n’en conserve que le hachage.</li>
				</ol>
				<p class="mb-0">
					Le Space d’exécution est obligatoire et devient le Space courant de l’IA. Un compte peut porter
					plusieurs jetons : utilisez-en un par IA ou client pour pouvoir les révoquer séparément. Chaque
					jeton indique sa dernière utilisation.
				</p>
			</div>
		</section>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">3. Relier l’IA au serveur</h2></div>
			<div class="card-body">
				<dl class="row">
					<dt class="col-lg-3">Adresse</dt>
					<dd class="col-lg-9">
						<code class="text-break">{{ endpoint }}</code>
						<text_copy :text-to-copy="endpoint" :always-visible="true" :show-text-confirmation="true" title="Copier l’adresse du serveur MCP" />
					</dd>
					<dt class="col-lg-3">Transport</dt>
					<dd class="col-lg-9">Streamable HTTP (JSON-RPC 2.0), requêtes <code>POST</code> uniquement.</dd>
					<dt class="col-lg-3">Authentification</dt>
					<dd class="col-lg-9"><code>Authorization: Bearer &lt;jeton&gt;</code></dd>
					<dt class="col-lg-3">Protocole</dt>
					<dd class="col-lg-9">
						Version annoncée : <code>2025-06-18</code> ; versions <code>2025-03-26</code> et
						<code>2024-11-05</code> acceptées. Capacité annoncée : outils uniquement, sans ressources ni
						prompts.
					</dd>
				</dl>
				<p class="mb-0">
					L’adresse ne comporte ni préfixe de langue ni chemin d’administration. Le jeton se place seulement
					dans l’en-tête d’authentification, jamais dans l’URL. Utilisez HTTPS : le serveur n’utilise pas OAuth.
				</p>

				<h3 class="h6 mt-4">DeepSeek Harness</h3>
				<p class="mb-2">
					Dans l’onglet <strong>Connecteurs</strong> de DSH, section <strong>Serveurs MCP personnalisés</strong>,
					cliquez sur <strong>Ajouter un serveur MCP</strong>, puis renseignez :
				</p>
				<ul class="mb-2">
					<li>
						<strong>Nom</strong> : <code>tycms</code> (lettres, chiffres, <code>-</code> et <code>_</code>,
						32 caractères au plus). C’est le nom du serveur, pas le jeton.
					</li>
					<li><strong>Type de connexion</strong> : <strong>URL</strong>, puis l’adresse <code>{{ endpoint }}</code>.</li>
					<li>
						<strong>Authentification</strong> : <strong>Jeton Bearer</strong>, puis collez le jeton TyCMS
						dans le champ <strong>Jeton</strong>.
					</li>
					<li>
						<strong>En-têtes</strong> : laissez-les vides ; DSH ajoute l’en-tête <code>Authorization</code>
						lui-même.
					</li>
				</ul>
				<p class="small text-body-secondary mb-2">
					Enregistrez puis utilisez <strong>Tester la connexion</strong> : DSH doit annoncer « Connecté, 5 outils ».
					Un message qui impose des lettres, des chiffres, <code>-</code> ou <code>_</code> jusqu’à 32 caractères
					concerne le <strong>nom</strong> du serveur ; le jeton TyCMS est un secret de 64 caractères
					hexadécimaux.
				</p>
				<p class="mb-2 mt-3">
					Pour un déploiement par fichier, ajoutez cette entrée au patch Cordis d’un bundle DSH. Le jeton est lu
					dans la variable d’environnement <code>TYCMS_MCP_TOKEN</code> du processus DSH : ne l’écrivez pas
					dans un fichier partagé.
				</p>
				<pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto"><code>{{ dshExample }}</code></pre>
				<p class="small text-body-secondary mt-2 mb-0">
					Après installation ou rechargement du bundle, DSH expose les outils sous ses propres noms, préfixés
					et normalisés (les points sont remplacés et un suffixe peut apparaître) : utilisez les noms présentés
					par le client.
				</p>

				<h3 class="h6 mt-4">Un autre client MCP</h3>
				<p class="mb-2">
					Déclarez un serveur MCP en transport Streamable HTTP avec l’adresse et l’en-tête
					<code>Authorization</code>. Un client qui ne sait utiliser que SSE ou qui n’accepte pas d’en-tête
					HTTP personnalisé ne pourra pas se connecter.
				</p>
				<pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto"><code>{{ curlExample }}</code></pre>
				<p class="small text-body-secondary mt-2 mb-0">
					Cette requête de test renvoie la liste des outils. Remplacez le jeton par le vôtre.
				</p>
			</div>
		</section>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">4. Outils et documentation pour l’IA</h2></div>
			<div class="card-body">
				<p>
					Le serveur expose cinq outils. L’IA écrit un programme avec une fonction <code>main()</code> et
					appelle les actions du registre. Le langage n’est ni PHP, ni JavaScript, ni SQL ; il n’a pas accès au
					shell, au système de fichiers ni à <code>eval</code>.
				</p>
				<div class="table-responsive">
					<table class="table align-middle">
						<thead>
							<tr><th scope="col">Outil</th><th scope="col">Rôle</th></tr>
						</thead>
						<tbody>
							<tr>
								<td><code>tycms.ping</code></td>
								<td>Vérifie la connexion et renvoie <code>ok</code>. Ne crée aucune exécution.</td>
							</tr>
							<tr>
								<td><code>tycms.list_actions</code></td>
								<td>
									Liste résumée des actions : identifiant, libellé, description, effet, type de
									retour et droits du compte (<code>allowed</code>, <code>missingPermissions</code>).
									Le détail se demande avec <code>tycms.get_actions</code>.
								</td>
							</tr>
							<tr>
								<td><code>tycms.get_actions</code></td>
								<td>
									Détail d’une ou plusieurs actions demandées par <code>ids</code> (vingt au
									maximum) : paramètres, exemple d’appel positionnel, schéma de retour
									(<code>returnSchema</code>) et permissions requises.
								</td>
							</tr>
							<tr>
								<td><code>tycms.list_context</code></td>
								<td>
									Variables de contexte (<code>$input</code>, <code>$principal</code>,
									<code>$space</code>, <code>$run</code>), Space courant, syntaxe d’appel et limite
									de taille de source.
								</td>
							</tr>
							<tr>
								<td><code>tycms.reference</code></td>
								<td>
									Référence : guide du langage, fonctions standard et modèle de données, sans le
									catalogue détaillé d’actions. Le paramètre facultatif <code>section</code> limite
									la réponse à une partie ; la section <code>extensions</code> contient les
									règles publiées par les extensions actives.
								</td>
							</tr>
							<tr>
								<td><code>tycms.run</code></td>
								<td>
									Exécute un programme : <code>source</code> obligatoire, <code>input</code> facultatif.
									Retourne <code>execution_id</code>, <code>status</code>, <code>output</code>,
									<code>message</code> et <code>diagnostics</code>.
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<p>
					Le catalogue suit les extensions actives et exclut les actions à effet externe : envoi
					d’e-mails, notifications, messages Telegram/Slack/Discord et écritures Google Sheets/Google
					Agenda. Les lectures Google Sheets/Agenda et les flux iCal restent disponibles si le compte a
					les droits correspondants.
					Chaque action indique ses permissions requises ; les droits effectifs restent ceux du compte de
					service. Une action dont <code>allowed</code> vaut <code>false</code> échouerait avec le diagnostic
					<code>ACCESS_DENIED</code> : l’IA doit demander le droit manquant au lieu de l’appeler.
				</p>
				<p class="small text-body-secondary mb-2">
					Actions de pages : <code>core::listPages</code>, <code>core::getPage</code>,
					<code>core::createPage</code>, <code>core::updatePage</code>, <code>core::setPageStatus</code>
					et <code>core::deletePage</code>, avec <code>PAGE_READ</code> et <code>PAGE_CRUD</code>.
					<code>getPage</code> renvoie la révision, <code>rawHtml</code>, <code>rawScss</code> et
					<code>dataJson</code> ; <code>updatePage</code> exige la révision et remplace tous les champs.
					Le document v3 est accepté comme chaîne JSON ou map TyCMS ; la conversion serveur préserve
					les objets vides.
					<code>deletePage</code> n’accepte qu’une page en corbeille (-2).
				</p>
				<p class="small text-body-secondary mb-0">
					Budgets MCP : ils se règlent dans <code>configuration.php</code> avec
					<code>mcp_max_source_bytes</code>, <code>mcp_max_run_seconds</code>,
					<code>mcp_max_loop_iterations_per_loop</code>, <code>mcp_max_loop_iterations</code>,
					<code>mcp_max_call_depth</code>, <code>mcp_max_action_calls</code> et
					<code>mcp_max_output_bytes</code>. La sortie effective est rappelée dans
					<code>tycms.reference</code> et <code>tycms.list_context</code> ; un dépassement échoue le run
					avec <code>OUTPUT_TOO_LARGE</code> et annule ses écritures.
				</p>

				<h3 class="h6 mt-4">Premier programme</h3>
				<pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto"><code>{{ programExample }}</code></pre>
				<p class="small text-body-secondary mt-2 mb-2">
					Les arguments des actions sont strictement positionnels. <code>tycms.reference</code>
					donne le langage, <code>tycms.list_actions</code> la liste résumée et
					<code>tycms.get_actions</code> le détail des actions choisies.
					En cas d’échec, <code>diagnostics</code> donne le code et la position de l’erreur.
				</p>

				<h3 class="h6 mt-4">Premier message pour l’IA</h3>
				<p class="mb-2">
					Le serveur envoie ses consignes de démarrage dans la réponse <code>initialize</code> (champ
					<code>instructions</code>). Si votre client ne les affiche pas, ce message guide l’IA vers la
					documentation du serveur :
				</p>
				<pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto"><code>{{ promptExample }}</code></pre>

				<h3 class="h6 mt-4">Documents complets servis par le serveur</h3>
				<p class="mb-2">
					Les mêmes documents sont servis en Markdown, avec un jeton ou depuis une session ROOT ouverte :
				</p>
				<ul class="mb-2">
					<li>
						<code class="text-break">{{ guideUrl }}</code> : guide du langage et de l’architecture
						d’exécution.
					</li>
					<li>
						<code class="text-break">{{ referenceUrl }}</code> : guide, fonctions standard et modèle
						de données, avec éventuellement la documentation des extensions actives.
					</li>
				</ul>
				<pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto"><code>{{ referenceCurlExample }}</code></pre>
				<p class="small text-body-secondary mt-2 mb-0">
					Sans session ROOT ouverte, ces adresses répondent <code>401</code> dans un navigateur : seul l’en-tête
					Bearer du jeton les ouvre.
				</p>
			</div>
		</section>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">5. Droits, sécurité et limites</h2></div>
			<div class="card-body">
				<ul class="mb-0">
					<li>
						Le jeton s’exécute avec l’identité du compte de service : jeton → compte → groupes → rôles →
						permissions. Chaque action revérifie les droits sur le Space réel de la ressource.
					</li>
					<li>Une exécution réussit ou échoue en bloc : un succès valide les écritures, un échec les annule.</li>
					<li>Plafond : 120 exécutions <code>tycms.run</code> par minute et par jeton.</li>
					<li>
						Budgets du langage : taille de la source et de la sortie, durée, boucles, profondeur d’appel et
						nombre d’appels d’actions sont bornés. Les valeurs exactes figurent dans
						<code>tycms.reference</code>.
					</li>
					<li>
						Chaque exécution est auditée dans <code>mcp_executions</code> (compte, Space, jeton, statut,
						durée, entrée et sortie bornées) ; la source n’est pas conservée, seul son hachage l’est.
					</li>
					<li>
						Un jeton perdu ou suspect se révoque dans <strong>Comptes de service</strong>, puis se remplace
						par un nouveau jeton.
					</li>
				</ul>
			</div>
		</section>

		<section class="card mb-4">
			<div class="card-header"><h2 class="h5 mb-0">6. Dépannage</h2></div>
			<div class="card-body">
				<div class="table-responsive">
					<table class="table align-middle mb-0">
						<thead>
							<tr>
								<th scope="col">Symptôme</th>
								<th scope="col">Cause probable</th>
								<th scope="col">À faire</th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><code>401</code> avec <code>WWW-Authenticate: Bearer</code></td>
								<td>
									Jeton absent, mal formé, expiré ou révoqué ; compte de service bloqué ou inactif ;
									jeton sans Space.
								</td>
								<td>
									Vérifiez le jeton et l’état du compte dans <strong>Comptes de service</strong>, puis
									créez un nouveau jeton si nécessaire.
								</td>
							</tr>
							<tr>
								<td>Page HTML ou <code>404</code></td>
								<td>
									Mauvaise adresse, chemin d’administration ou préfixe de langue ajouté ; extension
									Automatisation désactivée.
								</td>
								<td>
									Utilisez exactement <code class="text-break">{{ endpoint }}</code>. Vérifiez que
									l’extension <strong>Automatisation</strong> est active.
								</td>
							</tr>
							<tr>
								<td><code>429</code></td>
								<td>Plafond de 120 exécutions par minute atteint pour ce jeton.</td>
								<td>Attendez la minute suivante ou utilisez un jeton dédié.</td>
							</tr>
							<tr>
								<td>Aucun outil dans le client</td>
								<td>
									Transport SSE ou OAuth incompatible ; adresse erronée ; en-tête refusé ; échec du
									démarrage du serveur MCP.
								</td>
								<td>
									Choisissez Streamable HTTP, l’en-tête <code>Authorization</code> et l’adresse
									exacte ; consultez le journal du client MCP.
								</td>
							</tr>
							<tr>
								<td><code>tycms.run</code> retourne <code>status: failed</code></td>
								<td>Programme invalide, action inconnue ou permission absente.</td>
								<td>
									Lisez <code>diagnostics</code> ; faites appeler <code>tycms.reference</code>,
									<code>tycms.list_actions</code> et <code>tycms.get_actions</code> ; accordez les
									droits manquants au compte de service.
								</td>
							</tr>
							<tr>
								<td>Une action d’envoi ou d’écriture externe est inconnue</td>
								<td>
									Les actions à effet externe sont exclues du serveur MCP ; les lectures Google
									Sheets/Agenda restent disponibles.
								</td>
								<td>
									Utilisez les actions internes du catalogue ; un scénario d’automatisation reste le
									parcours prévu pour ces effets.
								</td>
							</tr>
							<tr>
								<td>
									<code>401</code> sur <code>/ai/mcp/guide</code> ou <code>/reference</code> dans le
									navigateur
								</td>
								<td>Aucune session ROOT ouverte et pas de jeton dans la requête.</td>
								<td>Ouvrez ces adresses avec une session ROOT ou fournissez l’en-tête Bearer.</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</section>
	</div>
</template>

<script>
import { adminPagePath } from '../../../application/adminPagePaths.js'

export default {
	computed: {
		isRoot() { return this.acl.isRoot() },
		serviceAccountsPath() { return adminPagePath('service_accounts') },
		origin() { return window.location.origin },
		endpoint() { return `${this.origin}/ai/mcp` },
		guideUrl() { return `${this.origin}/ai/mcp/guide` },
		referenceUrl() { return `${this.origin}/ai/mcp/reference` },
		dshExample() {
			return [
				'- insert:',
				'    - id: mcp-tycms',
				"      name: '@deepseek-ai/dsh-mcp-client'",
				'      config:',
				'        serverName: tycms',
				'        transport: streamable-http',
				'        url: ' + this.endpoint,
				'        headers:',
				"          Authorization: !!js '`Bearer ${process.env.TYCMS_MCP_TOKEN}`'",
				'        failOnStartupError: true',
			].join('\n')
		},
		curlExample() {
			return [
				'curl -sS -X POST "' + this.endpoint + '" \\',
				'  -H "Authorization: Bearer $TYCMS_MCP_TOKEN" \\',
				'  -H "Content-Type: application/json" \\',
				"  --data '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/list\"}'",
			].join('\n')
		},
		referenceCurlExample() {
			return 'curl -sS -H "Authorization: Bearer $TYCMS_MCP_TOKEN" "' + this.referenceUrl + '"'
		},
		programExample() {
			return [
				'function main() {',
				'    return "Bonjour depuis TyCMS";',
				'}',
			].join('\n')
		},
		promptExample() {
			return [
				'Tu es connecté au serveur MCP TyCMS. Avant d’écrire un programme, appelle les outils de',
				'documentation du serveur (reference, list_actions, get_actions et list_context). Le langage est celui',
				'des scénarios TyCMS : une fonction main(), des arguments positionnels et uniquement les',
				'actions du catalogue. Si une action est absente ou si un droit manque, explique-le-moi',
				'avec le diagnostic exact au lieu de contourner.',
			].join('\n')
		},
	},
}
</script>

<style scoped>
.mcp-documentation pre { white-space: pre; }
</style>
