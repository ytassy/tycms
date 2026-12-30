<template>
	<details class="card mb-3">
		<summary class="card-header fw-semibold">Aide sur les syntaxes des leçons</summary>
		<div class="card-body small">
			<h4 class="h6">Shortcodes</h4>
			<pre class="lms-syntax-help bg-body-tertiary p-2 rounded mb-3" v-html="highlight(shortcodes)" />

			<h4 class="h6">Marqueurs de leçon</h4>
			<pre class="lms-syntax-help bg-body-tertiary p-2 rounded mb-0" v-html="highlight(lessonMarkers)" />
		</div>
	</details>
</template>

<script>
export default {
	data() {
		return {
			shortcodes: `[[DIAGRAM,width=95%,theme=forest]]
flowchart LR
    A --&gt; B
[[/DIAGRAM]]

[[NOTE,Une précision de bas de page]]
[[IF_ROLE,Membre]]Réservé aux membres[[/IF_ROLE]]
[[PRINT_ONLY]]Visible seulement à l'impression[[/PRINT_ONLY]]
[[NO_PRINT_ONLY]]Masqué à l'impression[[/NO_PRINT_ONLY]]
[[PRINT_BTN]]
[[LINK,https://example.test/page,Texte du lien]]
[[VIDEO,bunny:123/identifiant-video]]
[[VIDEO,https://www.youtube.com/watch?v=...]]
[[AUDIO,https://example.test/audio.mp3]]

[[TABS]]
[[TAB,Premier onglet]]Contenu[[/TAB]]
[[TAB,Second onglet]]Contenu[[/TAB]]
[[/TABS]]

[[USER_name]], [[USER_email]], [[USER_id]]`,
			lessonMarkers: `[LESSON,id]                       [ALL_LESSONS]       [CONTENTS]
[LESSON_BTN,id,classe,libellé]    [COURSE_BTN,id,classe,libellé]
[YT,url,titre]                    [VIDEO,bunny:...]
[NOTE,texte]                      [NOTE_AL5,texte]
[TEXT_AL5]texte[/TEXT_AL]         /**5 texte **/
[PRINT_ONLY]...[/PRINT_ONLY]      [NO_PRINT_ONLY]...[/NO_PRINT_ONLY]
[PRINT_BTN,classe,texte]

[SECTION_BUILDER,h3, #364dff Initiation|1er degré, #364dff Suite|2e degré]
Contenu commun
[SB_1]Uniquement dans l'onglet 1[/SB_1]
[SB_2]Uniquement dans l'onglet 2[/SB_2]
[SB_1,2]Dans les onglets 1 et 2[/SB_1,2]
[SBNOT_1]Dans tous les onglets sauf le 1[/SBNOT_1]
[/SECTION_BUILDER]

[IF_ACCEPTED]Merci {user_jc_prenom} ! Accepté le [ACCEPTED_DATE,d/m/Y à H:i]**/
[IF_NOT_ACCEPTED]
[ACCEPT_BTN,btn btn-success,Je valide,J'accepte la charte]
**/`,
		}
	},
	methods: {
		highlight(text) {
			return text.replace(/(\[\[[^\]]+\]\]|\[[^\]]+\]|\/\*\*[\s\S]*?\*\/|\*\*\/)/g, '<span class="lms-marker">$1</span>')
		},
	},
}
</script>

<style scoped>
.lms-syntax-help {
	white-space: pre-wrap;
}

:deep(.lms-marker) {
	color: #001db1;
	font-weight: bold;
}
</style>
