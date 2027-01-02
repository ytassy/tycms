// Surface publique versionnée des extensions.
import { globalComponents } from './application/globalComponents.js';

export { useApplication } from './application/context.js';
export { useUi, ucFirst, formatDate, utcToLocal } from './application/ui.js';
export { registerRiaPage, registerExtensionStore } from './application/extensionRegistry.js';
export { registerAdminSidebarSection } from './application/adminSidebarRegistry.js';
export { registerAdminPage } from './application/adminPageRegistry.js';
export { registerExtensionConfigView } from './application/configViewRegistry.js';
export { registerPageForm, registerPageCanvas } from './components/administrator/pages/componentRegistry.js';
export { registerFormFieldComponent } from './components/common/forms/fieldRegistry.js';
export { registerPublicPageComponent } from './application/publicPageRegistry.js';
export {
	registerUserFormQuestionComponents,
	resolveUserFormQuestionComponent,
	registerUserFormRuntimeComponent,
	resolveUserFormRuntimeComponent,
} from './application/userFormRegistry.js';

export const Calendar = globalComponents.calendar;
export const RichTextEditor = globalComponents.rich_text_editor;
export const MarkdownEditor = globalComponents.markdown_editor;
export const AiChat = globalComponents.ai_chat;
export const SavingStatus = globalComponents.saving_status;
export const ItemStatus = globalComponents.item_status;
export const JsonEditor = globalComponents.json_editor;
export const FormRenderer = globalComponents.form_renderer;
export const CodeEditor = globalComponents.code_editor;
export const ColorInput = globalComponents.color_input;
export const BDropdown = globalComponents['b-dropdown'];
export const DropdownList = globalComponents.dropdown_list;
export const InputSwitch = globalComponents.input_switch;
export const IconPicker = globalComponents.icon_picker;
export const Modal = globalComponents.modal;
export const BPopover = globalComponents['b-popover'];
export const DeleteButton = globalComponents.delete_btn;
export const Spinner = globalComponents.spinner;
export const TextCopy = globalComponents.text_copy;
export const FileDnd = globalComponents.file_dnd;
export const MediaPlayer = globalComponents.mediaplayer;
export const SecureVideo = globalComponents.sec_video;
export const Tab = globalComponents.tab;
export const Tabs = globalComponents.tabs;
export const DataTable = globalComponents['data-table'];
export const Pagination = globalComponents.pagination;
export const CheckboxesDropdown = globalComponents.checkboxes_dropdown;
