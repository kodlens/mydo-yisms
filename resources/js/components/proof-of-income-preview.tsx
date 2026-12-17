import { Image } from 'antd';
import { FileText } from 'lucide-react';

type Props = {
    path?: string | null;
    alt: string;
};

// Shows a youth's uploaded Proof of Income for staff/admin evaluation. Images get an
// inline preview; PDFs get a link that opens the document in a new tab.
export default function ProofOfIncomePreview({ path, alt }: Props) {
    if (!path) {
        return <span className="text-xs text-slate-400 italic">No proof of income uploaded</span>;
    }

    const url = `/storage/${path.replace(/^\/?storage\//, '')}`;
    const isPdf = /\.pdf$/i.test(path);

    return (
        <div className="flex flex-col gap-2 py-1">
            {isPdf ? (
                <a
                    href={url}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex w-fit items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    <FileText size={16} className="text-red-600" />
                    View PDF document
                </a>
            ) : (
                <Image src={url} alt={alt} className="max-h-48 w-auto rounded-lg border border-slate-200 object-contain" height={140} />
            )}
            <a href={url} target="_blank" rel="noreferrer" className="text-xs font-semibold text-teal-700 hover:underline">
                Open in new tab ↗
            </a>
        </div>
    );
}
