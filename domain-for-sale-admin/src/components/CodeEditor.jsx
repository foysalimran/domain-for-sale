import Editor from "@monaco-editor/react";

import { cn } from "@/lib/utils";

/**
 * Monaco-based code editor for Custom CSS / JavaScript fields.
 *
 * @monaco-editor/react lazy-loads the Monaco core at runtime, so the admin
 * bundle stays small and the editor only initialises when a code field renders.
 * The value/onChange contract matches a plain <textarea>, so saving / preview
 * keep working unchanged.
 */
export default function CodeEditor({ language = "css", value = "", onChange, label, height = 260, className }) {
  return (
    <div className={cn("overflow-hidden rounded-md border border-gray-700 bg-[#1e1e1e]", className)}>
      <div className="flex items-center gap-2 border-b border-gray-700 px-3 py-1.5 text-xs text-gray-400">
        <span className="font-mono uppercase tracking-wide">{label || language}</span>
      </div>
      <Editor
        height={height}
        language={language}
        theme="vs-dark"
        value={value}
        onChange={(v) => onChange(v ?? "")}
        loading={null}
        options={{
          minimap: { enabled: false },
          fontSize: 13,
          lineNumbers: "on",
          scrollBeyondLastLine: false,
          automaticLayout: true,
          wordWrap: "on",
          tabSize: 2,
          renderLineHighlight: "line",
          smoothScrolling: true,
          padding: { top: 10, bottom: 10 },
          fixedOverflowWidgets: true,
          scrollbar: { alwaysConsumeMouseWheel: false },
        }}
      />
    </div>
  );
}
