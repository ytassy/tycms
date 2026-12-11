<template>
    <div class="mfa-app-links">
        <p class="small text-body-secondary mb-2">
            Sur votre smartphone, installez une de ces applications. Si c’est déjà le cas, passez à l’étape suivante.
        </p>
        <ul class="small mb-3">
            <li v-for="app in apps" :key="app.name">
                {{ app.name }} —
                <a :href="app.android" target="_blank" rel="noopener noreferrer">Android</a>
                ·
                <a :href="app.iphone" target="_blank" rel="noopener noreferrer">iPhone</a>
            </li>
        </ul>
    </div>
</template>

<script>
export default {
    data: () => ({
        apps: [
            {
                name: 'Google Authenticator',
                android: 'https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2',
                iphone: 'https://apps.apple.com/fr/app/google-authenticator/id388497605',
            },
            {
                name: 'Microsoft Authenticator',
                android: 'https://play.google.com/store/apps/details?id=com.azure.authenticator',
                iphone: 'https://apps.apple.com/fr/app/microsoft-authenticator/id983156458',
            },
            {
                name: 'Duo Mobile',
                android: 'https://play.google.com/store/apps/details?id=com.duosecurity.duomobile',
                iphone: 'https://apps.apple.com/fr/app/duo-mobile/id422663827',
            },
            {
                name: 'FreeOTP',
                android: 'https://play.google.com/store/apps/details?id=org.fedorahosted.freeotp',
                iphone: 'https://apps.apple.com/us/app/freeotp-authenticator/id872559395',
            },
            {
                name: 'Proton Authenticator',
                android: 'https://play.google.com/store/apps/details?id=proton.android.authenticator',
                iphone: 'https://apps.apple.com/fr/app/proton-authenticator/id6741758667',
            },
            {
                name: 'Bitwarden Authenticator',
                android: 'https://play.google.com/store/apps/details?id=com.bitwarden.authenticator',
                iphone: 'https://apps.apple.com/fr/app/bitwarden-authenticator/id6497335175',
            },
        ],
    }),
}
</script>
