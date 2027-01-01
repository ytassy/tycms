<template>
	<section>
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
			<div>
				<p class="text-body-secondary mb-0">Acceptations des leçons prérequises par les utilisateurs.</p>
			</div>
			<button type="button" class="btn btn-outline-secondary btn-sm" :disabled="store.loading" @click="load">Actualiser</button>
		</div>

		<div v-if="store.error" class="alert alert-danger" role="alert">{{ store.error }}</div>

		<div class="lms-filters card mb-3">
			<div class="card-body d-flex flex-wrap align-items-end gap-3 py-2">
				<div><label class="form-label small mb-1" for="lms-acceptance-search">Recherche</label><input id="lms-acceptance-search" v-model.trim="filters.search" class="form-control form-control-sm" type="search" placeholder="Utilisateur, cours ou leçon"></div>
				<div><label class="form-label small mb-1" for="lms-acceptance-course">Cours</label><select id="lms-acceptance-course" v-model="filters.course" class="form-select form-select-sm"><option value="">Tous</option><option v-for="course in store.courses" :key="course.id" :value="localized(course.title)">{{ localized(course.title) }}</option></select></div>
				<button type="button" class="btn btn-outline-secondary btn-sm" @click="filters = { search: '', course: '' }">Effacer</button>
			</div>
		</div>

		<div v-if="store.loading && !rows.length" class="py-3"><spinner /></div>
		<data-table v-else class="lms-table" :fields="fields" :items="rows" :pagination-enabled="true" :initial-per-page="20"
			:row-hover="true" :auto-scroll-enabled="true" default-sort-key="acceptedAt" table-class="align-middle">
			<template #cell_acceptedAt="{ item }">{{ formatDate(item.acceptedAt) }}</template>
			<template #cell_userLabel="{ item }">{{ item.userLabel }}</template>
			<template #cell_courseLabel="{ item }">{{ item.courseLabel }}</template>
			<template #cell_lessonLabel="{ item }">{{ item.lessonLabel }}</template>
			<template #empty>Aucune validation préalable.</template>
		</data-table>
	</section>
</template>

<script>
import { DataTable, Spinner, useUi } from '@tycms/api/v1'

export default {
	components: { 'data-table': DataTable, spinner: Spinner },
	setup() {
		return { ui: useUi() }
	},
	data() {
		return {
			filters: { search: '', course: '' },
			fields: [
				{ key: 'acceptedAt', label: 'Date', sortable: true },
				{ key: 'userLabel', label: 'Utilisateur', filter: 'search', sortable: true },
				{ key: 'courseLabel', label: 'Cours', filter: 'search', sortable: true },
				{ key: 'lessonLabel', label: 'Leçon', filter: 'search', sortable: true },
				{ key: 'contentHash', label: 'Empreinte', sortable: true },
			],
		}
	},
	computed: {
		store() { return this.ui.stores.useAdminLmsStore() },
		rows() {
			const query = this.filters.search.toLocaleLowerCase()
			return this.store.acceptances.map(acceptance => ({
				...acceptance,
				userLabel: acceptance.user || acceptance.email,
				courseLabel: this.localized(acceptance.courseTitle),
				lessonLabel: this.localized(acceptance.lessonTitle),
			})).filter(acceptance => {
				if (query && !`${acceptance.userLabel} ${acceptance.courseLabel} ${acceptance.lessonLabel}`.toLocaleLowerCase().includes(query)) return false
				if (this.filters.course !== '' && acceptance.courseLabel !== this.filters.course) return false
				return true
			})
		},
	},
	async mounted() {
		if (this.store.spaceId === null) await this.store.load()
		this.load()
	},
	methods: {
		load() { this.store.loadAcceptances() },
		localized(value) {
			if (typeof value === 'string') return value
			if (!value || typeof value !== 'object') return ''
			for (const locale of this.store.locales) if (value[locale]) return value[locale]
			return Object.values(value).find(text => typeof text === 'string' && text.trim() !== '') ?? ''
		},
		formatDate(value) {
			if (!value) return '—'
			const date = new Date(value.replace(' ', 'T') + (value.includes('Z') ? '' : 'Z'))
			return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('fr-FR')
		},
	},
}
</script>

<style scoped>
.lms-table :deep(table) { width: auto; max-width: 100%; }
</style>
