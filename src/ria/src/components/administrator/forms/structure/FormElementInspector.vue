<template>
	<div>
		<p v-if="!selection" class="text-body-secondary mb-0">Sélectionnez une page, une section ou un élément.</p>

		<template v-else-if="selection.type === 'page'">
			<LocalizedTextField v-model="selection.node.title" label="Titre de la page"
				:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
		</template>

		<template v-else-if="selection.type === 'section'">
			<LocalizedTextField v-model="selection.node.title" label="Titre de la section"
				:locales="locales" :locale="locale" :space-id="spaceId" :max-length="500" />
			<div class="form-check mt-2">
				<input id="form-section-show-title" v-model="selection.node.show_title" class="form-check-input" type="checkbox">
				<label class="form-check-label" for="form-section-show-title">Afficher le titre</label>
			</div>
		</template>

		<template v-else>
			<div class="mb-2">
				<span class="badge text-bg-secondary">{{ type?.label ?? selection.node.type }}</span>
				<span class="small text-body-secondary ms-2">{{ selection.node.id }}</span>
			</div>

			<FormStaticInspector v-if="selection.node.kind === 'static'" :question="selection.node" :type="type"
				:locales="locales" :locale="locale" :space-id="spaceId" />
			<FormQuestionInspector v-else-if="selection.node.kind === 'question'" :question="selection.node" :type="type"
				:locales="locales" :locale="locale" :space-id="spaceId" />
			<FormCaptchaInspector v-else-if="selection.node.type === 'form.technical.captcha'"
				:question="selection.node" />
			<FormSubmitInspector v-else-if="selection.node.kind === 'technical'" :question="selection.node"
				:locales="locales" :locale="locale" :space-id="spaceId" />
		</template>

		<div v-if="errors.length" class="alert alert-danger mt-3" role="alert">
			<div v-for="error in errors" :key="error.path + error.code">
				{{ error.path }} : {{ error.code }}
			</div>
		</div>
	</div>
</template>

<script>
import LocalizedTextField from '../../../common/LocalizedTextField.vue'
import FormQuestionInspector from './FormQuestionInspector.vue'
import FormStaticInspector from './FormStaticInspector.vue'
import FormSubmitInspector from './FormSubmitInspector.vue'
import FormCaptchaInspector from './FormCaptchaInspector.vue'

export default {
	components: { LocalizedTextField, FormQuestionInspector, FormStaticInspector, FormSubmitInspector, FormCaptchaInspector },
	props: {
		selection: { type: Object, default: null },
		type: { type: Object, default: null },
		locales: { type: Array, default: () => [] },
		locale: { type: String, default: 'fr' },
		spaceId: { type: Number, default: 0 },
		errors: { type: Array, default: () => [] },
	},
}
</script>
