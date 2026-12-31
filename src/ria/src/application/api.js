
//import exampleApi from './api/example_api.js'

import axios from "axios"

// Délais maximaux : une action courante ne doit pas laisser l'interface muette,
// et une opération lourde garde un plafond plus large sans bloquer indéfiniment.
const REQUEST_TIMEOUT_MS = 30000
const LONG_REQUEST_TIMEOUT_MS = 600000

const resolveTimeout = (options) => options.longRequest === true
	? LONG_REQUEST_TIMEOUT_MS
	: (options.timeout ?? REQUEST_TIMEOUT_MS)

const APImimeToExt = {
  'application/epub+zip':                      'epub',
  'application/pdf':                           'pdf',
  'application/zip':                           'zip',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
  'application/msword':                        'doc',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
  'image/jpeg':                                'jpg',
  'image/png':                                 'png',
  'image/webp':                                'webp',
  'audio/mpeg':                                'mp3',
  'video/mp4':                                 'mp4',
  'text/plain':                                'txt',
  'text/csv':                                  'csv',
}

function APIgetFilename(response, fallbackName = 'download') {
	// 1. Priorité : Content-Disposition
	const cd = response.headers['content-disposition']

	if (cd) {
		const match = cd.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/)
		if (match?.[1]) return match[1].replace(/['"]/g, '')
	}

	// 2. Extension depuis Content-Type
	const contentType = response.headers['content-type']?.split(';')[0].trim()
	const ext = APImimeToExt[contentType]

	return ext ? `${fallbackName}.${ext}` : fallbackName
}



export default {
	getApi(app)
	{
		return {

			//example : exampleApi.get(app),

			get(url, params, fileResponseExptected = false, options = {}){
				return this.request(url, 'get', params, fileResponseExptected, options);
			},

			post(url, params, fileResponseExptected = false, options = {}){
				return this.request(url, 'post', params, fileResponseExptected, options);
			},

			request: async (url, method = "get", formData = null, fileResponseExptected = false, options = {}) => {

				const silent = options.silent === true

				if (fileResponseExptected && method != 'get') throw new Error("Invalid API Args");

				if (formData && !(formData instanceof FormData))
				{
					for (let i in formData)
					{
						let value = formData[i];
						if (value === null) { }
						else if (typeof value === 'object' && !(value instanceof File) && !(value instanceof Blob)) formData[i] = JSON.stringify(value)
					}
				}
		
				return new Promise((resolve, reject) => {
					// Le store vient du contexte de la page : la Pinia ne dépend pas de la
					// dernière racine Vue montée. Le repli sert aux contextes réduits
					// (tests, appels hors application) qui ne fournissent pas bindStore.
					let appStore = app.bindStore === undefined
						? app.stores.useAppStore()
						: app.bindStore(app.stores.useAppStore);
					let nextApiUi = appStore.nextApiUi;
					if (nextApiUi != null) appStore.showModaleWait();

					let nextApiUiSuccess = () => {
						if (nextApiUi != null) {
							appStore.hideModaleWait();
							if (nextApiUi.useSuccessModale) appStore.showModaleSuccess(nextApiUi.textConfirm);
							else if (nextApiUi.textConfirm != "") appStore.showModaleConfirm(nextApiUi.textConfirm);

							appStore.resetNextApiUi();
						}

					}

					let nextApiUiError = () => {
						if (nextApiUi != null) {
							appStore.hideModaleWait();

							appStore.resetNextApiUi();
						}
					}

					let axiosGetParams = {
						params: formData
					}
					if (fileResponseExptected) axiosGetParams.responseType = 'blob';


					let isMessageOrErrorResponse = (data) => {
						return data?.error == true || data?.is_message == true;
					}

					// Une page HTML sur une route API signale une redirection ou une erreur
					// technique non structurée : ne jamais la considérer comme un succès.
					let reportUnexpectedHtml = (response) => {
						if (fileResponseExptected) return false

						let contentType = response?.headers?.['content-type']

						if (typeof contentType !== 'string' || !contentType.toLowerCase().includes('text/html')) return false

						let message = 'La session a peut-être expiré ou le serveur a renvoyé une page inattendue. Rechargez la page.'
						nextApiUiError()
						appStore.showModaleError(message)
						reject(new Error(message))

						return true
					}

					let processMessageOrErrorResponse = (data) => {
						// handle error
						nextApiUiError();

						let message_level = data?.message_level;
						
						if (data.message)
						{
							if (message_level == 'INFO') appStore.showModaleInfo(data.message)
							if (message_level == 'SUCCESS') appStore.showModaleSuccess(data.message)
							if (message_level == 'WARNING') appStore.showModaleWarning(data.message)
							if (message_level == 'DANGER') appStore.showModaleDanger(data.message)
							if (message_level == 'ERROR') appStore.showModaleError(data.message)
							else appStore.showModaleError(data.message)
						}
					}

					// Un échec sans réponse structurée ne doit pas rester invisible : c'est
					// ce silence qui faisait croire à des boutons « morts ».
					let reportFailure = (error) => {
						if (silent) return

						let message = error?.response?.data?.message

						if (typeof message === 'string' && message !== '') {
							appStore.showModaleError(message)
						} else if (!error?.response || error?.code === 'ECONNABORTED') {
							appStore.showModaleError('Le serveur ne répond pas. Vérifiez la connexion puis rechargez la page.')
						} else {
							// Une réponse d'erreur non structurée ne doit pas laisser l'action muette.
							appStore.showModaleError('La requête a échoué. Réessayez ou consultez les journaux.')
						}
					}

		
					if (method == 'get') axios.get(url, {
						...axiosGetParams,
						timeout: resolveTimeout(options),
						...(options.signal ? { signal: options.signal } : {}),
					})
						.then(function (response) {
							if (reportUnexpectedHtml(response)) return

							if (isMessageOrErrorResponse(response.data))
							{
								processMessageOrErrorResponse(response.data)
								reject(new Error(response.data.message || 'La requête a échoué.'))
							}
							else
							{
								// handle success
								nextApiUiSuccess();

								if (fileResponseExptected) {
									const fileName = APIgetFilename(response, 'fichier')
									const contentType = response.headers['content-type']?.split(';')[0].trim()

									resolve({
										data: response.data,
										fileName,
										contentType
									})
								} else {
									resolve(response.data);
								}
							}
							
						})
						.catch(function (error) {
							nextApiUiError();
							if (isMessageOrErrorResponse(error.response?.data)) {
								processMessageOrErrorResponse(error.response.data);
							} else {
								reportFailure(error);
							}
							reject(error);
						})
						.finally(function () {
							// always executed
						});
		
					const csrfToken = app.conf.getCsrfToken()
					const postOptions = csrfToken && new URL(url, window.location.href).origin === window.location.origin
						? { ...options, headers: { ...options.headers, 'X-CSRF-Token': csrfToken } }
						: options
					const postRequestOptions = {
						...postOptions,
						timeout: resolveTimeout(options),
						...(options.signal ? { signal: options.signal } : {}),
					}

					if (method == 'post') axios.post(url, formData, postRequestOptions)
						.then(function (response) {
							if (reportUnexpectedHtml(response)) return

							if (isMessageOrErrorResponse(response.data))
							{
								if (!silent) processMessageOrErrorResponse(response.data)
								reject(new Error(response.data.message || 'La requête a échoué.'))
								return
							}

							// handle success
							nextApiUiSuccess();
							resolve(response.data);
						})
						.catch(function (error) {
							// handle error
							console.log(error);
							nextApiUiError();

							reportFailure(error);
							reject(error);
						})
						.finally(function () {
							// always executed
						});
				})
		
				
			},

		}
	}
}
