import MarketingShell from '@/components/marketing-shell';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    BookOpenCheck,
    Building2,
    CheckCircle2,
    CircleAlert,
    Cloud,
    Cookie,
    Database,
    Eye,
    FileCheck2,
    LockKeyhole,
    Mail,
    Scale,
    ShieldCheck,
    UserRoundCheck,
    Users,
} from 'lucide-react';

const overview = [
    {
        title: 'Information we collect',
        body: 'Account and contact details, tenant configuration, employment or role information, training records, assessment responses, policy acknowledgements, compliance submissions, uploaded evidence, communications, and security and audit logs.',
        icon: Database,
    },
    {
        title: 'Why we process it',
        body: 'To provide and administer the platform, deliver requested workflows, secure accounts, maintain reliable compliance records, communicate service updates, support users, and meet legal obligations.',
        icon: Eye,
    },
    {
        title: 'How we protect it',
        body: 'We apply role-based access, authenticated file delivery, private storage patterns, audit logging, processor safeguards, and technical and organisational controls proportionate to the data and risk.',
        icon: LockKeyhole,
    },
    {
        title: 'Your CDPA rights',
        body: 'You may ask to be informed about use, access your personal information, object to processing, and request correction or deletion of false or misleading information, subject to applicable law.',
        icon: ShieldCheck,
    },
];

const contents = [
    ['scope', '1. Scope and legal framework'],
    ['roles', '2. Who is responsible for your data'],
    ['collection', '3. Information we collect'],
    ['sources', '4. How we obtain information'],
    ['purposes', '5. Purposes and lawful processing'],
    ['sensitive-data', '6. Sensitive data and children'],
    ['sharing', '7. Sharing and processors'],
    ['transfers', '8. Transfers outside Zimbabwe'],
    ['retention', '9. Retention and accuracy'],
    ['security', '10. Security and data breaches'],
    ['rights', '11. Your rights and requests'],
    ['cookies', '12. Cookies and communications'],
    ['contact', '13. Contact and complaints'],
    ['changes', '14. Changes to this policy'],
] as const;

const dataCategories = [
    {
        title: 'Identity and account data',
        description:
            'Name, email address, telephone number, job title, organisation, department, user role, login credentials, account status, and profile information.',
    },
    {
        title: 'Organisation and workspace data',
        description:
            'Tenant details, branding, locations, departments, invitations, user permissions, administrator settings, and workspace configuration.',
    },
    {
        title: 'Training and assessment data',
        description:
            'Course assignments, lesson progress, test responses, scores, attempts, completion records, acknowledgements, certificates, and related dates.',
    },
    {
        title: 'Compliance and evidence data',
        description:
            'Framework responses, submissions, reviewer assignments, scores, comments, policies, document versions, evidence files, review decisions, and approval history.',
    },
    {
        title: 'Communications and support data',
        description:
            'Messages sent to support, notification preferences, invitation and service-email delivery records, and information supplied when you ask us for help.',
    },
    {
        title: 'Technical, usage, and audit data',
        description:
            'IP address and device or browser information where logged, authentication activity, timestamps, download activity, security events, and records showing who performed an action and what changed.',
    },
];

const purposes = [
    [
        'Provide the service',
        'Create and administer accounts and tenant workspaces; deliver training, tests, certificates, policies, evidence reviews, compliance scoring, reports, exports, and notifications.',
    ],
    [
        'Keep the platform secure',
        'Authenticate users, enforce permissions, investigate misuse, prevent fraud or unauthorised access, troubleshoot faults, maintain backups, and preserve reliable audit trails.',
    ],
    [
        'Support and communicate',
        'Respond to enquiries and send invitations, password and account messages, workflow updates, service notices, and other communications requested by users or administrators.',
    ],
    [
        'Meet legal and compliance duties',
        'Maintain records, respond to lawful requests, manage incidents, establish or defend legal claims, and meet obligations imposed by the CDPA and other applicable laws.',
    ],
    [
        'Improve the platform',
        'Analyse aggregated or appropriately limited usage information to understand performance, reliability, accessibility, and which features need improvement.',
    ],
] as const;

const rights = [
    ['Be informed', 'Ask what personal information is processed and how it is used.'],
    ['Access', 'Request access to personal information in the custody of the relevant controller or processor.'],
    ['Object', 'Object to the processing of all or part of your personal information, including direct marketing.'],
    ['Correct', 'Request correction of personal information that is false, inaccurate, outdated, or misleading.'],
    [
        'Delete',
        'Request deletion of false or misleading personal information, where the request is supported by the CDPA and no lawful retention duty applies.',
    ],
    [
        'Withdraw consent',
        'Where processing relies on consent, withdraw it prospectively. Written consent for sensitive data may be withdrawn free of charge.',
    ],
] as const;

type PolicySectionProps = {
    id: string;
    number: string;
    title: string;
    icon: typeof Scale;
    children: React.ReactNode;
};

function PolicySection({ id, number, title, icon: Icon, children }: PolicySectionProps) {
    return (
        <Card id={id} className="border-border/70 scroll-mt-28 shadow-none">
            <CardHeader className="border-border/70 border-b">
                <div className="flex items-start gap-4">
                    <div className="bg-primary text-primary-foreground flex size-10 shrink-0 items-center justify-center rounded-xl">
                        <Icon className="size-5" aria-hidden="true" />
                    </div>
                    <div className="flex flex-col gap-1">
                        <CardDescription className="text-xs font-semibold tracking-[0.18em] uppercase">Section {number}</CardDescription>
                        <CardTitle className="text-xl md:text-2xl">{title}</CardTitle>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="text-muted-foreground flex flex-col gap-5 pt-6 text-sm leading-7 md:text-base md:leading-8">
                {children}
            </CardContent>
        </Card>
    );
}

export default function PrivacyPolicyPage() {
    return (
        <MarketingShell
            current="privacy"
            title="Privacy Policy | Privacy Cure Compliance"
            description="How Privacy Cure Compliance collects, uses, protects, retains, and shares personal information under Zimbabwe's Cyber and Data Protection Act [Chapter 12:07]."
        >
            <section className="border-border/70 from-background to-muted/50 border-b bg-gradient-to-b px-6 py-20 lg:px-16 lg:py-28">
                <div className="mx-auto w-full max-w-[1440px]">
                    <div className="max-w-4xl">
                        <div className="border-primary/20 bg-primary/10 text-primary inline-flex rounded-full border px-3 py-1 text-[10px] font-semibold tracking-[0.22em] uppercase">
                            Privacy policy · CDPA [Chapter 12:07]
                        </div>
                        <h1 className="text-foreground mt-6 text-4xl font-semibold tracking-[-0.04em] md:text-6xl">
                            Your information, handled with purpose, care, and accountability.
                        </h1>
                        <p className="text-muted-foreground mt-6 max-w-3xl text-base leading-8 md:text-lg">
                            This policy explains how Privacy Cure Compliance collects and processes personal information across our website, software
                            platform, authenticated tenant workspaces, training, notifications, evidence, documents, and compliance workflows.
                        </p>
                        <div className="text-muted-foreground mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                            <span>Effective: 8 September 2026</span>
                            <span>Version 2.0</span>
                        </div>
                    </div>
                </div>
            </section>

            <section className="px-6 py-16 lg:px-16 lg:py-20">
                <div className="mx-auto grid w-full max-w-[1440px] gap-6 lg:grid-cols-2">
                    {overview.map((item) => {
                        const Icon = item.icon;

                        return (
                            <Card key={item.title} className="border-border/70 shadow-none">
                                <CardHeader>
                                    <div className="bg-primary text-primary-foreground flex size-11 items-center justify-center rounded-xl">
                                        <Icon className="size-5" aria-hidden="true" />
                                    </div>
                                    <CardTitle className="mt-3 text-xl">{item.title}</CardTitle>
                                    <CardDescription className="text-sm leading-7">{item.body}</CardDescription>
                                </CardHeader>
                            </Card>
                        );
                    })}
                </div>
            </section>

            <section className="border-border/70 bg-muted/40 border-y px-6 py-16 lg:px-16 lg:py-24">
                <div className="mx-auto grid w-full max-w-[1440px] gap-10 lg:grid-cols-[320px_minmax(0,1fr)]">
                    <aside className="lg:sticky lg:top-24 lg:self-start">
                        <p className="text-primary text-xs font-semibold tracking-[0.2em] uppercase">Policy contents</p>
                        <nav aria-label="Privacy policy sections" className="mt-5">
                            <ol className="flex flex-col gap-1">
                                {contents.map(([id, label]) => (
                                    <li key={id}>
                                        <a
                                            href={`#${id}`}
                                            className="text-muted-foreground hover:bg-background hover:text-foreground focus-visible:ring-ring block rounded-lg px-3 py-2 text-sm transition-colors focus-visible:ring-2 focus-visible:outline-none"
                                        >
                                            {label}
                                        </a>
                                    </li>
                                ))}
                            </ol>
                        </nav>

                        <Alert className="mt-8">
                            <BookOpenCheck aria-hidden="true" />
                            <AlertTitle>Primary legal reference</AlertTitle>
                            <AlertDescription>
                                <a
                                    href="https://www.potraz.gov.zw/wp-content/uploads/2025/02/Cyber-and-Data-Protection-Act-Chapter-1207.pdf"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-foreground decoration-border hover:decoration-foreground font-medium underline underline-offset-4"
                                >
                                    Cyber and Data Protection Act [Chapter 12:07]
                                </a>
                            </AlertDescription>
                        </Alert>
                    </aside>

                    <div className="flex min-w-0 flex-col gap-6">
                        <Alert>
                            <CircleAlert aria-hidden="true" />
                            <AlertTitle>About this notice</AlertTitle>
                            <AlertDescription>
                                This policy supports the transparency duties in sections 13 to 16 of the CDPA. It does not replace a tenant
                                organisation&apos;s own employee, customer, or stakeholder privacy notice where that organisation decides why and how
                                information is processed.
                            </AlertDescription>
                        </Alert>

                        <PolicySection id="scope" number="01" title="Scope and legal framework" icon={Scale}>
                            <p>
                                This policy applies when you visit Privacy Cure&apos;s public pages, register or use an account, participate in a
                                tenant&apos;s training or compliance programme, upload or review material, receive platform communications, or contact
                                us for support.
                            </p>
                            <p>
                                Our approach is informed by Zimbabwe&apos;s Cyber and Data Protection Act [Chapter 12:07] (the{' '}
                                <strong className="text-foreground">CDPA</strong>), including its requirements for necessary, fair, lawful, and
                                transparent processing; specified purposes; data minimisation; accuracy; limited retention; security; and
                                accountability. Other laws, contractual duties, or sector rules may also apply to a particular tenant or record.
                            </p>
                        </PolicySection>

                        <PolicySection id="roles" number="02" title="Who is responsible for your data" icon={Building2}>
                            <p>
                                Privacy roles depend on the context. Privacy Cure Compliance acts as a{' '}
                                <strong className="text-foreground">data controller</strong> when we decide why and how to process information for our
                                public website, account administration, platform security, support, service communications, and our own business
                                operations.
                            </p>
                            <p>
                                For personal information placed in a tenant workspace, the tenant organisation will usually be the controller because
                                it decides why the information is collected and how the workflow is used. Privacy Cure will generally act as its{' '}
                                <strong className="text-foreground">data processor</strong>, processing that information on documented instructions
                                and under the applicable service agreement. The facts and applicable law determine the role in every case.
                            </p>
                            <p>
                                If your request concerns information submitted by your employer or another tenant, contacting that organisation first
                                is often the fastest route. We will assist the responsible tenant where required.
                            </p>
                        </PolicySection>

                        <PolicySection id="collection" number="03" title="Information we collect" icon={Database}>
                            <div className="grid gap-4 md:grid-cols-2">
                                {dataCategories.map((category) => (
                                    <div key={category.title} className="border-border/70 bg-muted/30 rounded-xl border p-4">
                                        <h3 className="text-foreground font-semibold">{category.title}</h3>
                                        <p className="mt-2 text-sm leading-7">{category.description}</p>
                                    </div>
                                ))}
                            </div>
                            <p>
                                The information collected in a particular workflow depends on the tenant&apos;s configuration and your actions. Please
                                do not upload personal information that is unnecessary for the stated purpose, particularly sensitive information
                                about another person.
                            </p>
                        </PolicySection>

                        <PolicySection id="sources" number="04" title="How we obtain information" icon={Users}>
                            <p>We may obtain personal information:</p>
                            <ul className="marker:text-primary flex list-disc flex-col gap-2 pl-5">
                                <li>
                                    directly from you when you register, complete a profile or form, submit a response, upload a file, or contact us;
                                </li>
                                <li>
                                    from the tenant organisation that invites you, manages your employment or participation, assigns work, or
                                    administers the workspace;
                                </li>
                                <li>from other authorised users who assign, review, approve, comment on, or report on a workflow; and</li>
                                <li>automatically through authentication, audit, security, and ordinary technical operation of the platform.</li>
                            </ul>
                            <p>
                                Where information is required, the relevant screen or tenant process should identify whether providing it is
                                compulsory and the likely consequence of not providing it. In many cases, missing required account or workflow
                                information means we cannot create access, complete the requested action, or produce a reliable compliance record.
                            </p>
                        </PolicySection>

                        <PolicySection id="purposes" number="05" title="Purposes and lawful processing" icon={FileCheck2}>
                            <p>
                                In line with sections 8 to 10 and section 13 of the CDPA, we process information only where the processing is
                                necessary, fair, lawful, and tied to an explicit and legitimate purpose. Depending on the activity, processing may
                                rely on your consent, compliance with a legal obligation, protection of vital interests, a public-interest function,
                                or legitimate interests that are not overridden by your interests or fundamental rights and freedoms.
                            </p>
                            <div className="flex flex-col gap-4">
                                {purposes.map(([title, description]) => (
                                    <div key={title} className="flex gap-3">
                                        <CheckCircle2 className="text-primary mt-1 size-5 shrink-0" aria-hidden="true" />
                                        <div>
                                            <h3 className="text-foreground font-semibold">{title}</h3>
                                            <p className="mt-1 text-sm leading-7">{description}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <p>
                                When a tenant controls the information, that tenant is responsible for identifying and communicating the applicable
                                purpose and lawful justification. We do not use tenant content for unrelated advertising, and we do not sell personal
                                information.
                            </p>
                        </PolicySection>

                        <PolicySection id="sensitive-data" number="06" title="Sensitive data and children" icon={UserRoundCheck}>
                            <p>
                                The CDPA treats a broad range of information as sensitive, including information about health, genetics, race or
                                ethnic origin, political or religious beliefs, trade-union membership, sex life, criminal history, education,
                                finances, employment history, age, gender, marital or family status, and information presenting a major risk to a
                                person&apos;s rights.
                            </p>
                            <p>
                                Sensitive data must not be entered into the platform unless it is necessary for an authorised purpose and the
                                responsible controller has obtained written consent or can rely on a specific exception under section 11 or 12 of the
                                CDPA. Access should be limited to authorised people, and only the minimum necessary information should be collected.
                            </p>
                            <p>
                                The platform is intended for organisations and their authorised users, not for children acting independently. Under
                                the CDPA, a child is a person under 18. If a tenant uses the platform for a person under 18, the tenant must ensure
                                that a competent person has provided the required consent and that appropriate safeguards and notices are in place.
                            </p>
                        </PolicySection>

                        <PolicySection id="sharing" number="07" title="Sharing and processors" icon={Users}>
                            <p>We may disclose personal information only as necessary to:</p>
                            <ul className="marker:text-primary flex list-disc flex-col gap-2 pl-5">
                                <li>
                                    the tenant, its authorised administrators, reviewers, managers, or other users according to workspace permissions;
                                </li>
                                <li>
                                    service providers that support hosting, storage, email delivery, security, maintenance, support, and authorised
                                    professional services;
                                </li>
                                <li>
                                    regulators, courts, law-enforcement bodies, or other recipients where disclosure is required or permitted by law;
                                    or
                                </li>
                                <li>
                                    a successor or transaction adviser in a lawful merger, restructuring, financing, or transfer of the business,
                                    subject to appropriate safeguards.
                                </li>
                            </ul>
                            <p>
                                In accordance with sections 17 and 18 of the CDPA, processors are expected to act only on the controller&apos;s
                                instructions, provide sufficient technical and organisational security guarantees, and be bound by a written contract
                                or other legal instrument requiring appropriate security. Recipients receive only the information reasonably needed
                                for their function.
                            </p>
                        </PolicySection>

                        <PolicySection id="transfers" number="08" title="Transfers outside Zimbabwe" icon={Cloud}>
                            <p>
                                Some service providers or technical infrastructure may process or store information outside Zimbabwe. Before a
                                cross-border transfer, the responsible controller must consider sections 28 and 29 of the CDPA and any applicable
                                directions or authorisations from the Data Protection Authority.
                            </p>
                            <p>
                                A transfer should be made only where the recipient country or international organisation ensures an adequate level of
                                protection and the transfer supports the controller&apos;s lawful tasks, or where a permitted exception applies. Such
                                exceptions can include unambiguous consent, necessity for a relevant contract, important public-interest or
                                legal-claims grounds, or protection of vital interests. Contractual, access, confidentiality, and security safeguards
                                will be used where appropriate.
                            </p>
                        </PolicySection>

                        <PolicySection id="retention" number="09" title="Retention and accuracy" icon={Database}>
                            <p>
                                We retain personal information only for as long as it is necessary for the stated purpose, the tenant&apos;s
                                documented instructions, applicable contractual commitments, dispute management, or a legal or regulatory retention
                                requirement. Retention periods vary because an active account, a security log, an evidence file, and a completed
                                policy acknowledgement serve different purposes.
                            </p>
                            <p>
                                Tenant administrators control parts of the workspace lifecycle. Following account or tenant closure, information may
                                remain for a limited period in protected backups or archives before deletion or anonymisation, unless a longer lawful
                                hold is required. Audit records may be kept where necessary to preserve the integrity of a compliance record or
                                establish, exercise, or defend legal claims.
                            </p>
                            <p>
                                We take reasonable steps to keep information accurate and up to date and to correct or remove inaccurate, false, or
                                misleading information without undue delay when a valid request is confirmed.
                            </p>
                        </PolicySection>

                        <PolicySection id="security" number="10" title="Security and data breaches" icon={LockKeyhole}>
                            <p>
                                Section 18 of the CDPA requires technical and organisational measures that protect the security, integrity, and
                                confidentiality of information against negligent or unauthorised loss, destruction, alteration, access, or other
                                processing. Our controls include permission boundaries, authentication, protected file access, audit trails,
                                operational monitoring, and processor due diligence. No internet service can promise absolute security, so we review
                                controls in light of the technology, implementation cost, nature of the data, and risk to people.
                            </p>
                            <p>
                                We investigate suspected incidents, contain and remediate confirmed breaches, preserve necessary evidence, and support
                                affected tenants. Where Privacy Cure is the controller, we will notify the Data Protection Authority within 24 hours
                                as required by section 19, subject to any applicable regulatory directions. Where we act as processor, we will notify
                                and assist the responsible tenant so it can meet its obligations. Affected people will be informed where required by
                                law or where notification is appropriate to help reduce harm.
                            </p>
                        </PolicySection>

                        <PolicySection id="rights" number="11" title="Your rights and requests" icon={ShieldCheck}>
                            <p>Subject to the CDPA and any lawful limitations, you may exercise the following rights:</p>
                            <div className="grid gap-4 md:grid-cols-2">
                                {rights.map(([title, description]) => (
                                    <div key={title} className="border-border/70 bg-muted/30 rounded-xl border p-4">
                                        <h3 className="text-foreground font-semibold">{title}</h3>
                                        <p className="mt-2 text-sm leading-7">{description}</p>
                                    </div>
                                ))}
                            </div>
                            <p>
                                To protect you and other users, we may need to verify your identity, clarify the scope of a request, or refer it to
                                the relevant tenant controller. We may preserve information that must be retained by law, is needed to protect another
                                person&apos;s rights, or forms part of a valid legal or compliance record. We will explain the applicable reason if a
                                request cannot be fulfilled in full.
                            </p>
                            <p>
                                The platform may calculate training results, completion status, reminders, and compliance scores automatically. These
                                outputs support authorised users and are not intended by Privacy Cure to make legal or similarly significant decisions
                                about a person without appropriate human review.
                            </p>
                        </PolicySection>

                        <PolicySection id="cookies" number="12" title="Cookies and communications" icon={Cookie}>
                            <p>
                                The service uses cookies and similar local technologies that are necessary to keep sessions active, remember security
                                or interface preferences, and protect the platform. You can configure your browser to block cookies, but essential
                                features such as sign-in may then stop working correctly.
                            </p>
                            <p>
                                Service communications—including invitations, password messages, assignment updates, workflow notices, and security
                                alerts—are part of operating your account or tenant workspace. If we send direct marketing, you may object free of
                                charge or use the unsubscribe method provided. Opting out of marketing does not stop essential service or security
                                messages.
                            </p>
                        </PolicySection>

                        <PolicySection id="contact" number="13" title="Contact and complaints" icon={Mail}>
                            <p>
                                Send privacy questions or requests to{' '}
                                <a
                                    className="text-foreground decoration-border hover:decoration-foreground font-medium underline underline-offset-4"
                                    href="mailto:dpo@privacycure.com"
                                >
                                    dpo@privacycure.com
                                </a>
                                . Please include enough detail to identify the relevant account, tenant, and information, but do not send passwords or
                                unnecessary sensitive data.
                            </p>
                            <address className="not-italic">
                                Privacy Cure Compliance
                                <br />
                                <a href="https://maps.google.com/?q=Wealthsmith,+1+Manzil+Road,+Mt+Pleasant,+Harare,+Zimbabwe">
                                    Wealthsmith, 1 Manzil Road, Mt Pleasant, Harare, Zimbabwe
                                </a>
                            </address>
                            <p>
                                You may also raise a complaint with the Postal and Telecommunications Regulatory Authority of Zimbabwe (POTRAZ), which
                                is designated as the Data Protection Authority under section 5 of the CDPA. Visit{' '}
                                <a
                                    className="text-foreground decoration-border hover:decoration-foreground font-medium underline underline-offset-4"
                                    href="https://www.potraz.gov.zw/"
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    the POTRAZ website
                                </a>{' '}
                                for current contact and complaints information.
                            </p>
                        </PolicySection>

                        <PolicySection id="changes" number="14" title="Changes to this policy" icon={CheckCircle2}>
                            <p>
                                We may update this policy when the platform, our processing, or applicable legal and regulatory requirements change.
                                The effective date and version at the top of the page identify the current notice. If a change materially affects how
                                we process personal information, we will take reasonable steps to bring it to the attention of affected users or
                                tenant administrators.
                            </p>
                        </PolicySection>
                    </div>
                </div>
            </section>
        </MarketingShell>
    );
}
