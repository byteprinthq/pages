import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { base } from '../api';

export async function download(entry?: number) {
    try {
        const { data } = await http.get<Blob>(`${base}/agreements.csv`, { params: entry ? { entry } : {}, responseType: 'blob', timeout: 120_000 });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(data);
        link.download = 'agreements.csv';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 10_000);
    } catch (cause) {
        toast.error(httpErrorToHuman(cause));
    }
}
