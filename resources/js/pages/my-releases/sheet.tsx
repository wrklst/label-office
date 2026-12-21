import type { ComponentProps } from 'react';
import MetadataSheet from '@/pages/my-agreements/sheet';
import { index } from '@/routes/my-releases';

/** The metadata sheet of one track a release intake asks about. */
export default function IntakeSheet(
    props: ComponentProps<typeof MetadataSheet>,
) {
    return <MetadataSheet {...props} />;
}

IntakeSheet.layout = {
    breadcrumbs: [{ title: 'My releases', href: index() }],
};
