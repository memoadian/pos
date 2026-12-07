import '../../../public/pos-offline-runtime.js';

// Las promesas de escritura esperan transaction.oncomplete, no solamente
// el éxito del request: no se confirma un cobro antes de persistirlo.
const runtime = globalThis.PosOfflineRuntime;
export const { getAll, get, put, remove, clear, replaceAll, mutate } = runtime;
