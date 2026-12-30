// <reference types="cypress" />
import 'cypress-axe'

/**
 * An axe scan of the public pages a visitor meets first, against WCAG 2.1 A and AA.
 *
 * Only serious and critical findings fail the run. A failure prints a table of the rule, how many
 * elements it hit and the first selector, so the log says what to fix.
 */

const siteUrl = (path) => `${Cypress.config('baseUrl').replace(/\/?$/, '/')}${path}`

const scan = () => {
  cy.injectAxe()
  cy.checkA11y(
    'main',
    {
      runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
      includedImpacts: ['serious', 'critical'],
    },
    (violations) => {
      cy.task('log', `${violations.length} accessibility violation(s)`)
      cy.task('table', violations.map(({ id, impact, nodes }) => ({
        rule: id,
        impact,
        elements: nodes.length,
        first: nodes[0].target.join(' '),
      })))
    }
  )
}

describe('Accessibility of the public pages', () => {
  it('gives footer social icons at least 3:1 contrast against the gradient', () => {
    // The test site's default template is Cassiopeia
    cy.visit(siteUrl('index.php?template=joomla'))

    cy.get('.footer').then(($footer) => {
      const gradient = getComputedStyle($footer[0]).backgroundImage
      const backgrounds = gradient.match(/rgba?\([^)]+\)/g)
      expect(backgrounds, 'footer gradient colours').to.have.length.at.least(2)

      const luminance = (colour) => {
        const channels = colour.match(/[\d.]+/g).slice(0, 3).map((value) => {
          const channel = Number(value) / 255
          return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
        })

        return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2]
      }

      cy.wrap($footer).find('.soc a').should('have.length.at.least', 1).each(($link) => {
        const icon = $link.find('[aria-hidden="true"], svg')[0]
        expect(icon, 'social icon').to.exist
        const foreground = luminance(getComputedStyle(icon).color)

        backgrounds.forEach((background) => {
          const value = luminance(background)
          const contrast = (Math.max(foreground, value) + 0.05) / (Math.min(foreground, value) + 0.05)
          expect(contrast, 'icon contrast').to.be.at.least(3)
        })
      })
    })
  })

  it('starts with a skip link to the main content', () => {
    // The test site's default template is Cassiopeia
    cy.visit(siteUrl('index.php?option=com_jed&view=extensions&template=joomla'))

    cy.get('a[href]').first().should('have.class', 'skip-link').focus()
    cy.focused().should('have.text', 'Skip to main content').then(($link) => {
      // The link slides in when it gets focus
      cy.wrap($link).should(() => expect($link[0].getBoundingClientRect().top).to.be.at.least(0))
    })
    cy.focused().click()

    cy.location('hash').should('equal', '#content')
    cy.location('search').should('contain', 'view=extensions')
    cy.get('main#content').should('exist')
  })

  it('has no serious problem on the catalogue', () => {
    cy.visit(siteUrl('index.php?option=com_jed&view=extensions'))
    cy.get('.card--extension').should('exist')
    scan()
  })

  it('has no serious problem on a listing page', () => {
    cy.visit(siteUrl('index.php?option=com_jed&view=extensions'))
    cy.get('.card--extension .card__extension-title').first().click()
    cy.get('main h2').should('exist')
    scan()
  })

  it('has no serious problem on the categories page', () => {
    cy.visit(siteUrl('index.php?option=com_jed&view=categories'))
    scan()
  })

  it('has no serious problem on the registration form', () => {
    cy.visit(siteUrl('index.php?option=com_users&view=registration'))
    scan()
  })
})
