/**
 * GestoreMio - Editor Visual Rico (TipTap) para Contratos e Modelos
 */

import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import classNames from 'classnames';
import { useEffect } from 'react';
import { Bold, Italic, List } from 'react-feather';
import { useColorScheme } from '$app/common/colors';
import { CONTRACT_VARIABLES } from './types';

interface ContractRichEditorProps {
  value: string;
  onChange: (html: string) => void;
  minHeight?: string;
}

export function ContractRichEditor({
  value,
  onChange,
  minHeight = '220px',
}: ContractRichEditorProps) {
  const colors = useColorScheme();

  const editor = useEditor({
    extensions: [StarterKit],
    content: value || '',
    onUpdate: ({ editor: ed }) => {
      onChange(ed.getHTML());
    },
    editorProps: {
      attributes: {
        class:
          'prose prose-sm dark:prose-invert max-w-none focus:outline-none p-3 text-xs leading-relaxed',
        style: `min-height: ${minHeight};`,
      },
    },
  });

  // Sync external template changes into TipTap without losing cursor on normal typing
  useEffect(() => {
    if (!editor) return;
    if (value !== editor.getHTML()) {
      editor.commands.setContent(value || '', { emitUpdate: false });
    }
  }, [value, editor]);

  const insertVariable = (token: string) => {
    if (!editor) return;
    editor.chain().focus().insertContent(` ${token} `).run();
  };

  if (!editor) return null;

  return (
    <div
      className="rounded-lg border overflow-hidden"
      style={{ borderColor: colors.$24, backgroundColor: colors.$1 }}
    >
      {/* Formatting Toolbar */}
      <div
        className="px-2.5 py-1.5 border-b flex flex-wrap items-center gap-1"
        style={{ borderColor: colors.$24, backgroundColor: colors.$2 }}
      >
        <button
          type="button"
          onClick={() => editor.chain().focus().toggleBold().run()}
          className={classNames('p-1.5 rounded text-xs transition', {
            'bg-indigo-600 text-white': editor.isActive('bold'),
            'hover:bg-gray-200 dark:hover:bg-gray-700': !editor.isActive('bold'),
          })}
          title="Negrito"
        >
          <Bold size={13} />
        </button>

        <button
          type="button"
          onClick={() => editor.chain().focus().toggleItalic().run()}
          className={classNames('p-1.5 rounded text-xs transition', {
            'bg-indigo-600 text-white': editor.isActive('italic'),
            'hover:bg-gray-200 dark:hover:bg-gray-700':
              !editor.isActive('italic'),
          })}
          title="Itálico"
        >
          <Italic size={13} />
        </button>

        <button
          type="button"
          onClick={() =>
            editor.chain().focus().toggleHeading({ level: 2 }).run()
          }
          className={classNames('px-2 py-1 rounded text-[11px] font-bold', {
            'bg-indigo-600 text-white': editor.isActive('heading', {
              level: 2,
            }),
            'hover:bg-gray-200 dark:hover:bg-gray-700': !editor.isActive(
              'heading',
              { level: 2 }
            ),
          })}
          title="Título"
        >
          H2
        </button>

        <button
          type="button"
          onClick={() =>
            editor.chain().focus().toggleHeading({ level: 3 }).run()
          }
          className={classNames('px-2 py-1 rounded text-[11px] font-bold', {
            'bg-indigo-600 text-white': editor.isActive('heading', {
              level: 3,
            }),
            'hover:bg-gray-200 dark:hover:bg-gray-700': !editor.isActive(
              'heading',
              { level: 3 }
            ),
          })}
          title="Subtítulo"
        >
          H3
        </button>

        <button
          type="button"
          onClick={() => editor.chain().focus().toggleBulletList().run()}
          className={classNames('p-1.5 rounded text-xs transition', {
            'bg-indigo-600 text-white': editor.isActive('bulletList'),
            'hover:bg-gray-200 dark:hover:bg-gray-700':
              !editor.isActive('bulletList'),
          })}
          title="Lista"
        >
          <List size={13} />
        </button>

        <div className="h-4 w-px bg-gray-300 dark:bg-gray-700 mx-1" />

        <div className="flex flex-wrap gap-1">
          {CONTRACT_VARIABLES.map((v) => (
            <button
              key={v.key}
              type="button"
              onClick={() => insertVariable(v.key)}
              className="px-1.5 py-0.5 rounded bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 text-[10px] font-medium hover:bg-indigo-500/20 transition"
              title={`Inserir ${v.key}`}
            >
              + {v.label}
            </button>
          ))}
        </div>
      </div>

      {/* Editor Surface */}
      <div className="max-h-[340px] overflow-y-auto" style={{ color: colors.$3 }}>
        <EditorContent editor={editor} />
      </div>
    </div>
  );
}
