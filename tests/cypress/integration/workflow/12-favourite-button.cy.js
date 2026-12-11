// <reference types="cypress" />

/**
 * The bookmark (favourite) button on the catalogue cards and on a listing: big enough to hit,
 * named after its listing, and clickable on a card without following the card's link.
 */

describe('Favourite button', { testIsolation: false }, () => {
  const timestamp = Date.now()

  const user = {
    name: 'JED Test Favourites',
    username: `jed-fav-${timestamp}`,
    password: 'TestPassw0rd!1',
    email: `jed-fav-${timestamp}@example.test`,
  }

  // Absolute, because Cypress reads a relative URL with a dot before the first slash as a host
  const listUrl = () => `${Cypress.config('baseUrl').replace(/\/?$/, '/')}index.php?option=com_jed&view=extensions`

  const firstCard = () => cy.get('.card--extension').first()

  const atLeast24px = ($button) => {
    const rect = $button[0].getBoundingClientRect()

    expect(rect.width, 'button width').to.be.at.least(24)
    expect(rect.height, 'button height').to.be.at.least(24)
  }

  let cardTitle
  let cardLink

  it('registers and logs in a user', () => {
    cy.clearCookies()
    cy.visit('index.php?option=com_users&view=registration')
    cy.get('#jform_name').type(user.name)
    cy.get('#jform_username').type(user.username)
    cy.get('#jform_password1').type(user.password)
    cy.get('#jform_password2').type(user.password)
    cy.get('#jform_email1').type(user.email)
    cy.get('#member-registration button[type=submit]').click()

    cy.clearCookies()
    cy.doFrontendLogin(user.username, user.password, false)
  })

  it('names the listing and bookmarks it from a card without opening it', () => {
    cy.visit(listUrl())

    firstCard().find('.card__extension-title').then(($link) => {
      cardTitle = $link.text().trim()
      cardLink = $link.prop('href')
    })

    firstCard().find('.jed-favorite-btn').then(($button) => {
      expect($button.attr('aria-label')).to.contain(cardTitle)
      expect($button.attr('aria-pressed')).to.equal('false')
      atLeast24px($button)
    })

    // A real click: Cypress refuses it if the card's link covers the button
    firstCard().find('.jed-favorite-btn').click()
    firstCard().find('.jed-favorite-btn').should('have.attr', 'aria-pressed', 'true')
    cy.location('href').should('not.eq', cardLink)
    cy.get('.card--extension').should('have.length.at.least', 2)
  })

  it('keeps the button out of the listing heading', () => {
    // The page lists other extensions with their own buttons further down
    const headingButton = () => cy.get('h1').parent().find('.jed-favorite-btn')

    cy.then(() => cy.visit(cardLink))

    cy.get('h1').should('have.length', 1).then(($h1) => {
      expect($h1.text().trim()).to.equal(cardTitle)
      expect($h1.find('.jed-favorite-btn')).to.have.length(0)
    })

    headingButton().should('have.attr', 'aria-pressed', 'true').then(($button) => {
      expect($button.attr('aria-label')).to.contain(cardTitle)
      atLeast24px($button)
    })

    // Undone, so the user's favourites are left empty
    headingButton().click()
    headingButton().should('have.attr', 'aria-pressed', 'false')
  })
})
