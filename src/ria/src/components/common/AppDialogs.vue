<template>
	<template v-if="isDialogHost">
		<ModalWait />
		<ModalSuccess />
		<ModalMessage />
		<ModalQuestion />
		<ModalInput />
	</template>
</template>

<script>
import ModalMessage from './modales/modal_message.vue'
import ModalQuestion from './modales/modal_question.vue'
import ModalInput from './modales/modal_input.vue'
import ModalSuccess from './modales/modal_success.vue'
import ModalWait from './modales/modal_wait.vue'

// Une page n'a qu'un seul hôte de dialogues : toutes ses racines Vue partagent la
// même Pinia, deux hôtes afficheraient donc deux fois la même modale. Le premier
// monté prend le rôle ; les montages suivants (composants de page, extensions qui
// gardent `common_app`) restent inertes.
let hostClaimed = false

export default {
	components: { ModalMessage, ModalQuestion, ModalInput, ModalSuccess, ModalWait },

	data: () => ({ isDialogHost: false }),

	created() {
		if (hostClaimed) return

		hostClaimed = true
		this.isDialogHost = true
	},

	beforeUnmount() {
		if (this.isDialogHost) hostClaimed = false
	},
}
</script>
