import {
    registerPageCanvas,
    registerExtensionConfigView,
    registerExtensionStore,
    registerAdminPage,
    registerPublicPageComponent,
} from '@tycms/api/v1';
import LmsCatalogue from './LmsCatalogue.vue';
import LmsTopicsPage from './LmsTopicsPage.vue';
import LmsLessonsPage from './LmsLessonsPage.vue';
import LmsLessonEditorPage from './LmsLessonEditorPage.vue';
import LmsCategoryEditorPage from './LmsCategoryEditorPage.vue';
import LmsCourseEditorPage from './LmsCourseEditorPage.vue';
import LmsTopicEditorPage from './LmsTopicEditorPage.vue';
import LmsOrdersPage from './LmsOrdersPage.vue';
import LmsAcceptancesPage from './LmsAcceptancesPage.vue';
import LmsSettingsPage from './LmsSettingsPage.vue';
import CourseListCanvas from './CourseListCanvas.vue';
import LmsConfig from './LmsConfig.vue';
import './public/lms.css';
import CourseProgress from './public/CourseProgress.vue';
import LessonAcceptSelf from './public/LessonAcceptSelf.vue';
import LessonCheck from './public/LessonCheck.vue';
import LessonPrintButton from './public/LessonPrintButton.vue';
import VoiceButton from './public/VoiceButton.vue';
import { useAdminLmsStore } from './stores.js';

// Les pages LMS sont des routes du shell d'administration. Le composant est
// monté dans la zone de contenu ; aucun écran autonome séparé n'est conservé.
const LMS_SECTION = {
    id: 'lms',
    label: 'LMS',
    order: 50,
    defaultOpen: true,
    extension: 'plg_lms',
    permission: 'plg_lms__VIEW',
};

/** Le Core installe ses mixins, directives et stores lors du montage de ses pages. */
export function registerFrontend() {
    registerPageCanvas('lms/course-list', CourseListCanvas);
    // Vue de configuration résolue par l’écran Extensions du Core.
    registerExtensionConfigView('lms/config', LmsConfig);
    registerExtensionStore('useAdminLmsStore', useAdminLmsStore);

    // Racines Vue des pages cours et leçon : coches, progression, lecture, impression.
    registerPublicPageComponent('lms/lesson-check', LessonCheck);
    registerPublicPageComponent('lms/course-progress', CourseProgress);
    registerPublicPageComponent('lms/lesson-accept-self', LessonAcceptSelf);
    registerPublicPageComponent('lms/voice-button', VoiceButton);
    registerPublicPageComponent('lms/print-button', LessonPrintButton);

    registerAdminPage({
        id: 'lms.categories',
        label: 'Catégories',
        icon: 'fa-solid fa-folder-tree',
        order: 10,
        route: '/lms/categories',
        component: LmsCatalogue,
        props: { section: 'categories' },
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.courses',
        label: 'Cours',
        icon: 'fa-solid fa-book',
        order: 20,
        route: '/lms/courses',
        component: LmsCatalogue,
        props: { section: 'courses' },
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.category.new',
        label: 'Nouvelle catégorie',
        order: 1,
        route: '/lms/categories/new',
        component: LmsCategoryEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.category.edit',
        label: 'Modifier la catégorie',
        order: 2,
        route: '/lms/categories/:categoryId(\\d+)',
        component: LmsCategoryEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.course.new',
        label: 'Nouveau cours',
        order: 1,
        route: '/lms/courses/new',
        component: LmsCourseEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.course.edit',
        label: 'Modifier le cours',
        order: 2,
        route: '/lms/courses/:courseId(\\d+)',
        component: LmsCourseEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.topics',
        label: 'Topics',
        icon: 'fa-solid fa-list-ol',
        order: 30,
        route: '/lms/topics',
        component: LmsTopicsPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.topic.new',
        label: 'Nouveau topic',
        order: 1,
        route: '/lms/topics/new',
        component: LmsTopicEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.topic.edit',
        label: 'Modifier le topic',
        order: 2,
        route: '/lms/topics/:topicId(\\d+)',
        component: LmsTopicEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.lessons',
        label: 'Leçons',
        icon: 'fa-solid fa-file-lines',
        order: 40,
        route: '/lms/lessons',
        component: LmsLessonsPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.lesson.new',
        label: 'Nouvelle leçon',
        order: 1,
        route: '/lms/lessons/new',
        component: LmsLessonEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.lesson.edit',
        label: 'Modifier la leçon',
        order: 2,
        route: '/lms/lessons/:lessonId(\\d+)',
        component: LmsLessonEditorPage,
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
        hidden: true,
    });

    registerAdminPage({
        id: 'lms.orders',
        label: 'Commandes',
        icon: 'fa-solid fa-cart-shopping',
        order: 50,
        route: '/lms/orders',
        component: LmsOrdersPage,
        section: LMS_SECTION,
        permission: 'plg_lms__ORDERS',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.acceptances',
        label: 'Prérequis',
        icon: 'fa-solid fa-check-circle',
        order: 60,
        route: '/lms/acceptances',
        component: LmsAcceptancesPage,
        section: LMS_SECTION,
        permission: 'plg_lms__ACCEPTANCES',
        extension: 'plg_lms',
    });

    registerAdminPage({
        id: 'lms.settings',
        label: 'Paramètres',
        icon: 'fa-solid fa-gear',
        order: 70,
        route: '/lms/settings',
        component: LmsSettingsPage,
        section: LMS_SECTION,
        permission: 'plg_lms__ADMIN',
        extension: 'plg_lms',
    });
}
