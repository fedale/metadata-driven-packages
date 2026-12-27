# CRM

Companies, people and sales opportunities: who works on each, the contacts of an opportunity and
their role, the history of its stages, the activities done, the tasks to do and the notes. Labels
are in English, with an Italian translation.

It needs metadata-driven **1.15.0** or later: an application before it does not know the sample
records, and refuses this version. On 1.14, install the one before by name: `fedale/crm@1.0.0`.

It installs empty. To try it with something in it, ask for the **sample records**, below.

## After the install

1. **Activate the workflows** (`/admin/workflows`, the seven named *CRM: …*). A package's workflows
   are installed as drafts: until an admin activates them, the rules below marked with * do not hold.
   Activate them as someone who can give the role `ROLE_CRM_AUTOMATION`, a super admin for instance:
   they stop working if that person leaves the workspace.
2. **Add the members** (*CRM → Members*): a name and the **email of their account**. A package cannot
   point at the accounts themselves, so whoever joins or leaves the workspace is added or removed
   here by hand.
3. **Give the roles**: `ROLE_CRM_USER` to whoever works in the CRM, `ROLE_CRM_MANAGER` to whoever
   also keeps the members and deletes companies, people and opportunities. Give
   `ROLE_CRM_AUTOMATION` to no one: the workflows act as it.

## The sample records

Fifteen invented companies and their thirty people, 25 opportunities in every stage, in euros,
dollars and pounds (one in Swiss francs), with their contacts, stage history, activities, tasks and
notes: enough to fill the *Pipeline* board and dashboard. They come only if asked for:

- **at the install**, with the box *Load the sample records too*, or
  `metadata:package:install fedale/crm --with-samples`;
- **later**, with *Load…* on *Manage → Packages → Installed*, or
  `metadata:package:samples:load fedale/crm`.

Their dates are counted from the day they are loaded, so the open opportunities always close in the
weeks ahead. In the first days of January little is *won this year*.

**My work** shows what belongs to the member with the email of your account, so it starts empty. In
*CRM → Members*, change the email of a sample member (*Grace Okoye* has the most to do) to your
own.

When you are done, take them away with *Remove…* on the same page, or with
`metadata:package:samples:remove fedale/crm`: those you changed, and those your own records point
at, are kept unless you ask for all of them. The lines the workflows add to the stage history of a
sample opportunity you move are records of yours: they keep it too.

## What is in it

| Object | What it holds |
|---|---|
| `company`, `person` | The customers, prospects and their people, each with an owner |
| `opportunity` | A sale: its stage, amount, probability, expected close |
| `opportunity_contact` | A person in an opportunity, with a role; of any company |
| `stage_history` | Each stage an opportunity went through, when and by whom |
| `activity`, `task`, `note` | What happened, what is to do, free text; each on any number of companies, people and opportunities |
| `member` | Who works in the CRM |

The view **Opportunities · Pipeline** is a board: the opportunities in a lane per stage, each lane with
its count and a total per currency, never added together, and a filter by owner. Drag a card to
another lane, or use its *Move to…* menu, to change its stage: the rules below hold as for any other
change, and a move to *Lost* asks for the reason first.

Two dashboards: **My work** (the open opportunities and the tasks of whoever reads it) and
**Pipeline** (by stage, filtered by owner; the amounts in EUR, USD and GBP, a chart each, as a chart
adds a total of its own; the other currencies in a list: copy a chart for one you use often). The form **New opportunity**
writes an opportunity with its contacts.

## The rules

- **Probability***: a new stage sets it (new 10, screening 20, meeting 40, proposal 60); then it is
  yours to change. Won is always 100, lost always 0. The percentages are in the workflow *CRM:
  opportunity rules*: change them there.
- **Closing***: won and lost set *Closed on*, unless the write gives one, as an import of past
  opportunities does. Reopening empties it, with the reason of the loss. *Expected close* is never
  touched.
- **Reason of the loss***: asked for a lost opportunity, empty in any other stage.
- **Stage history***: a line for each change of stage, written with it. The first line of a new
  opportunity follows a moment later, in the background. No one changes a line.
- **Contacts**: a person is once in an opportunity. One primary contact at most*: a new one takes the
  place of the one before.
- **Amounts***: an amount needs its currency.
- **Duplicates***: a company with the domain of another one (`www.` and case aside), or a person with
  the email of another one, is saved; whoever saved it gets a notification. A domain is written
  alone, without `https://` nor a path.
- **Consent**: granted or denied, it keeps its date*. *May receive marketing* is yes only for a
  consent granted and *Do not contact* off.

## Limits

- **Imports**: each opportunity, person or company with an email or a domain starts a workflow, and
  a workspace runs 100 a minute (`app.workflow.runs_per_minute`). A file with more opportunities is
  refused: import it in parts, or raise the limit first.
- **The contacts of an opportunity saved already** are changed from their own list, *Opportunity
  contacts*, not in the page of the opportunity.
- Two people making two contacts primary at the very same moment may leave both so.
- There is no one timeline of activities, tasks and notes: the page of a company, a person or an
  opportunity lists each of them on its own.
