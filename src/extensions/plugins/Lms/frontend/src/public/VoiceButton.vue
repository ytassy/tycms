<script>
/**
 * Lecture du contenu par la synthèse vocale du navigateur.
 *
 * Lecture, pause et arrêt, avec un panneau de réglages (voix, vitesse, ton,
 * volume) conservé dans le navigateur. Le texte est lu par blocs du contenu,
 * ce qui permet de reprendre après une pause et de surligner le bloc courant.
 * Aucun service distant n'est appelé.
 */
const SETTINGS_KEY = 'lms_tts_settings'

export default {
	props: {
		target: { type: String, default: '#lms-lesson-content' },
	},
	data: () => ({
		speaking: false,
		paused: false,
		settingsOpen: false,
		voices: [],
		settings: { voice: '', rate: 1, pitch: 1, volume: 1 },
		blocks: [],
		blockIndex: 0,
		utterance: null,
	}),
	computed: {
		lang() {
			return document.documentElement.lang || 'fr-FR'
		},
	},
	mounted() {
		const stored = this.readSettings()
		if (stored) this.settings = { ...this.settings, ...stored }

		this.loadVoices()
		if ('speechSynthesis' in window) {
			window.speechSynthesis.addEventListener('voiceschanged', this.loadVoices)
		}
		window.addEventListener('beforeunload', this.cancel)
	},
	beforeUnmount() {
		window.speechSynthesis?.removeEventListener('voiceschanged', this.loadVoices)
		window.removeEventListener('beforeunload', this.cancel)
		this.cancel()
	},
	watch: {
		settings: {
			deep: true,
			handler(value) {
				try {
					window.localStorage.setItem(SETTINGS_KEY, JSON.stringify(value))
				} catch {
					// Réglages non mémorisés : la lecture fonctionne quand même.
				}
			},
		},
	},
	methods: {
		readSettings() {
			try {
				const raw = window.localStorage.getItem(SETTINGS_KEY)
				return raw === null ? null : JSON.parse(raw)
			} catch {
				return null
			}
		},
		loadVoices() {
			if (!('speechSynthesis' in window)) return

			this.voices = window.speechSynthesis.getVoices()
			if (!this.settings.voice && this.voices.length > 0) {
				const matching = this.voices.find((voice) => voice.lang === this.lang) ?? this.voices[0]
				this.settings = { ...this.settings, voice: matching.voiceURI }
			}
		},
		/** Blocs de texte du contenu, sans les médias ni les contrôles. */
		collectBlocks() {
			const root = document.querySelector(this.target)
			if (root === null) return []

			const ignored = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'INPUT', 'BUTTON', 'TEXTAREA', 'SELECT',
				'SVG', 'IFRAME', 'CANVAS', 'VIDEO', 'AUDIO', 'IMG', 'FIGURE', 'FIGCAPTION', 'OBJECT', 'EMBED'])

			return Array.from(root.querySelectorAll('h1, h2, h3, h4, h5, h6, p, li, blockquote, td, th'))
				.filter((element) => !ignored.has(element.tagName) && (element.innerText || '').trim() !== '')
		},
		toggle() {
			if (this.speaking) {
				this.pause()
				return
			}

			if (this.paused) {
				window.speechSynthesis.resume()
				this.paused = false
				this.speaking = true
				return
			}

			this.blocks = this.collectBlocks()
			this.blockIndex = 0
			this.speakCurrent()
		},
		stop() {
			this.cancel()
			this.speaking = false
			this.paused = false
		},
		pause() {
			window.speechSynthesis?.pause()
			this.paused = true
			this.speaking = false
		},
		cancel() {
			window.speechSynthesis?.cancel()
			this.utterance = null
			this.clearHighlight()
		},
		speakCurrent() {
			const block = this.blocks[this.blockIndex]
			if (block === undefined) {
				this.stop()
				return
			}

			this.clearHighlight()
			block.classList.add('lms-tts-reading')

			const utterance = new SpeechSynthesisUtterance((block.innerText || '').trim())
			const voice = this.voices.find((candidate) => candidate.voiceURI === this.settings.voice)
			if (voice) utterance.voice = voice
			utterance.rate = Number(this.settings.rate)
			utterance.pitch = Number(this.settings.pitch)
			utterance.volume = Number(this.settings.volume)
			utterance.onend = () => {
				if (this.utterance !== utterance) return
				this.blockIndex += 1
				this.speakCurrent()
			}
			utterance.onerror = () => this.stop()

			this.utterance = utterance
			window.speechSynthesis.speak(utterance)
			this.speaking = true
		},
		clearHighlight() {
			document.querySelectorAll('.lms-tts-reading').forEach((element) => element.classList.remove('lms-tts-reading'))
		},
	},
}
</script>

<template>
	<div class="lms-voice d-inline-flex align-items-center gap-2">
		<button type="button" class="btn btn-sm btn-outline-secondary" @click="toggle"
			:aria-label="speaking ? 'Mettre la lecture en pause' : (paused ? 'Reprendre la lecture' : 'Écouter la leçon')">
			<i class="fa-solid" :class="speaking ? 'fa-pause' : 'fa-play'" aria-hidden="true"></i>
			<span class="ms-1">{{ speaking ? 'Pause' : (paused ? 'Reprendre' : 'Écouter') }}</span>
		</button>

		<button v-if="speaking || paused" type="button" class="btn btn-sm btn-outline-secondary" aria-label="Arrêter la lecture" @click="stop">
			<i class="fa-solid fa-stop" aria-hidden="true"></i>
		</button>

		<button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Réglages de la synthèse vocale"
			:aria-expanded="settingsOpen ? 'true' : 'false'" @click="settingsOpen = !settingsOpen">
			<i class="fa-solid fa-gear" aria-hidden="true"></i>
		</button>

		<div v-if="settingsOpen" class="lms-voice-settings card p-3">
			<label class="form-label small" for="lms-voice-choice">Voix</label>
			<select id="lms-voice-choice" v-model="settings.voice" class="form-select form-select-sm mb-2">
				<option v-for="voice in voices" :key="voice.voiceURI" :value="voice.voiceURI">{{ voice.name }}</option>
			</select>

			<label class="form-label small" for="lms-voice-rate">Vitesse {{ settings.rate }}</label>
			<input id="lms-voice-rate" v-model.number="settings.rate" class="form-range mb-2" type="range" min="0.5" max="2" step="0.1">

			<label class="form-label small" for="lms-voice-pitch">Ton {{ settings.pitch }}</label>
			<input id="lms-voice-pitch" v-model.number="settings.pitch" class="form-range mb-2" type="range" min="0" max="2" step="0.1">

			<label class="form-label small" for="lms-voice-volume">Volume {{ settings.volume }}</label>
			<input id="lms-voice-volume" v-model.number="settings.volume" class="form-range" type="range" min="0" max="1" step="0.1">
		</div>
	</div>
</template>
