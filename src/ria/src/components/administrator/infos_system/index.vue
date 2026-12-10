<template>
	<section>
		<div v-if="error" class="alert alert-danger mt-3" role="alert">{{ error }}</div>

		<tabs>
			<template v-if="mode === 'information'">
				<tab label="Sécurité" icon="fa-solid fa-shield-halved">
					<security />
				</tab>
				<tab label="Routes" icon="fa-solid fa-location-arrow">
					<spinner v-if="processing" />
					<routes v-else-if="data" :data="data.routes"></routes>
				</tab>
				<tab label="PHP" icon="fa-brands fa-php">
					<spinner v-if="processing" />
					<php v-else-if="data" :data="data.php"></php>
				</tab>
			</template>

			<template v-else>
				<tab label="Jobs" icon="fa-solid fa-list-check">
					<template #default="{ active }">
						<jobs :active="active" />
					</template>
				</tab>
				<tab label="Mails" icon="fa-solid fa-envelope">
					<template #default="{ active }">
						<mail_logs :active="active" />
					</template>
				</tab>
				<tab label="Documentation" icon="fa-solid fa-book">
					<template #default="{ active }">
						<documentation :active="active" />
					</template>
				</tab>
			</template>
		</tabs>
	</section>
</template>

<script>

import documentation from './documentation.vue'
import jobs from './jobs.vue'
import mail_logs from './mail_logs.vue'
import php from './php.vue'
import routes from './routes.vue'
import security from './security.vue'

export default {

	components: { documentation, jobs, mail_logs, php, routes, security },

	props: {
		// La page Informations et la page Travaux partagent les sous-composants
		// existants ; seul le jeu d'onglets change.
		mode: { type: String, default: 'information' },
	},

	data() {
		return {
			error: null,
			processing: true,
			data: null,
		}
	},

	async mounted() {

		// Les onglets Routes et PHP dépendent de cette lecture ; les autres
		// chargent leurs propres données à leur première ouverture.
		if (this.mode !== 'information') {
			this.processing = false
			return
		}

		try {
			const response = await this.api.get('/administrator/api/infos_system')
			this.data = response;
		} catch (exception) {
			this.error = exception instanceof Error ? exception.message : 'Une erreur inconnue est survenue.'
		} finally {
			this.processing = false
		}
	},
}
</script>
