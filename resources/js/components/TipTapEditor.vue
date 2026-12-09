<template>
  <div class="border border-gray-300 dark:border-gray-600 rounded-md" @click="focusEditor" style="cursor:text">
    <div class="flex gap-2 p-2 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800">
      <button type="button" class="px-2 py-1 text-sm" @click.prevent="toggle('bold')"><strong>B</strong></button>
      <button type="button" class="px-2 py-1 text-sm italic" @click.prevent="toggle('italic')">I</button>
      <button type="button" class="px-2 py-1 text-sm underline" @click.prevent="toggle('underline')">U</button>
      <button type="button" class="px-2 py-1 text-sm" @click.prevent="insertBullet">• List</button>
      <button type="button" class="px-2 py-1 text-sm" @click.prevent="onImage">Image</button>
      <input ref="fileInput" type="file" accept="image/*" class="hidden" @change="uploadAndInsert" />
    </div>
    <p v-if="uploadError" role="alert" class="p-2 text-sm text-red-600">{{ uploadError }}</p>
    <EditorContent :editor="editor" class="editor bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 w-full" />
  </div>
  
</template>

<script setup lang="ts">
import { ref, onBeforeUnmount, watch } from 'vue';
import { Editor, EditorContent } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { uploadImageToTaskitBucket } from '@/services/supabaseClient';

interface Props {
  modelValue: string;
}
const props = defineProps<Props>();
const emit = defineEmits<{ 'update:modelValue': [val: string] }>();

const fileInput = ref<HTMLInputElement | null>(null);
const uploadError = ref('');

const editor = new Editor({
  extensions: [StarterKit, Image],
  content: props.modelValue || '',
  onUpdate: ({ editor }) => emit('update:modelValue', editor.getHTML()),
});

watch(() => props.modelValue, (val) => {
  if (val !== editor.getHTML()) {
    editor.commands.setContent(val || '', false);
  }
});

onBeforeUnmount(() => editor.destroy());

function toggle(cmd: 'bold' | 'italic' | 'underline') {
  const map: any = { bold: 'toggleBold', italic: 'toggleItalic', underline: 'toggleUnderline' };
  (editor as any).chain().focus()[map[cmd]]().run();
}

function insertBullet() {
  (editor as any).chain().focus().toggleBulletList().run();
}

function onImage() {
  fileInput.value?.click();
}

async function uploadAndInsert(e: Event) {
  const target = e.target as HTMLInputElement;
  const file = target.files?.[0];
  if (!file) return;
  uploadError.value = '';
  try {
    const url = await uploadImageToTaskitBucket(file);
    (editor as any).chain().focus().setImage({ src: url }).run();
  } catch {
    uploadError.value = 'Unable to upload image. Please try again.';
  } finally {
    if (fileInput.value) fileInput.value.value = '';
  }
}

function focusEditor() {
  if (editor && !editor.isFocused) {
    (editor as any).chain().focus().run();
  }
}
</script>

<style scoped>
.editor :deep(.ProseMirror) {
  min-height: 120px;
  padding: 12px;
  outline: none;
  border: 0;
}
.editor :deep(.ProseMirror:focus) {
  outline: none;
}
.editor :deep(p) {
  margin: 0;
}
</style>


