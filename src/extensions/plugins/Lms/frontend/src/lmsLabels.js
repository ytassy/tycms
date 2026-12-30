export function statusIcon(published) {
	return published === false || Number(published) === 0 ? '✖' : '▶'
}

export function plainTitle(value, localize) {
	return typeof localize === 'function' ? localize(value) : (typeof value === 'string' ? value : '')
}

export function categoryLabel(category, categories, localize) {
	if (!category) return ''
	const parent = category.parentId ? categories.find(candidate => candidate.id === category.parentId) : null
	const parentText = parent ? plainTitle(parent.title, localize) + ' -- ' : ''
	return `${statusIcon(category.published)} ${parentText}${plainTitle(category.title, localize)}`
}

export function coursePublication(course, spaceId) {
	return (course.publications ?? []).find(publication => Number(publication.spaceId) === Number(spaceId))
		?? (course.publications ?? [])[0]
}

export function courseLabel(course, categories, spaceId, localize) {
	if (!course) return ''
	const publication = coursePublication(course, spaceId)
	const category = categories.find(candidate => candidate.id === publication?.categoryId)
	const categoryText = category
		? `${statusIcon(category.published)} ${plainTitle(category.title, localize)} -- `
		: ''
	return `${categoryText}${statusIcon(course.published)} ${plainTitle(course.title, localize)}`
}

export function topicLabel(topic, courses, categories, spaceId, localize) {
	if (!topic) return ''
	const course = courses.find(candidate => candidate.id === topic.courseId)
	const publication = course ? coursePublication(course, spaceId) : null
	const category = categories.find(candidate => candidate.id === publication?.categoryId)
	const prefix = category
		? `${statusIcon(category.published)} ${plainTitle(category.title, localize)} -- `
		: ''
	return `${prefix}${course ? `${statusIcon(course.published)} ${plainTitle(course.title, localize)} -- ` : ''}`
		+ `${statusIcon(topic.published)} ${plainTitle(topic.title, localize)}`
}

export function lessonLabel(lesson, topics, courses, categories, spaceId, localize) {
	if (!lesson) return ''
	const topic = topics.find(candidate => candidate.id === lesson.topicId)
	const prefix = topic ? `${topicLabel(topic, courses, categories, spaceId, localize)} -- ` : ''
	return `${prefix}${statusIcon(lesson.published)} ${plainTitle(lesson.title, localize)}`
}
